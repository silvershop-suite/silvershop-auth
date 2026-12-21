<?php

declare(strict_types=1);

namespace SilverShop\Auth\Form;

use Psr\Log\LoggerInterface;
use SilverShop\Auth\AuthConfig;
use SilverShop\Auth\Service\ExistingAccountNotice;
use SilverShop\Checkout\ShopMemberFactory;
use SilverShop\Extension\ShopConfigExtension;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Cache\RateLimiter;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\ConfirmedPasswordField;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\HiddenField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\Validation\RequiredFieldsValidator;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\Security\IdentityStore;
use SilverStripe\Security\Member;
use Throwable;

/**
 * Customer create-account form. Mirrors what SilverShop's checkout membership step does
 * ({@link \SilverShop\Checkout\Component\Membership}) but as a standalone, themeable form:
 * build the member through {@link ShopMemberFactory} (reusing its duplicate + password checks),
 * add it to the shop CustomerGroup, opt it into the newsletter when asked, then sign it in.
 */
class RegisterForm extends Form
{
    public function __construct(Controller $controller, string $name = 'RegisterForm')
    {
        $fields = $this->buildFields($controller);
        $actions = FieldList::create(
            FormAction::create('doRegister', _t(self::class . '.CreateAccount', 'Create account'))
                ->setUseButtonTag(true)
        );
        $validator = RequiredFieldsValidator::create($this->requiredFieldNames());

        parent::__construct($controller, $name, $fields, $actions, $validator);

        $this->protectAgainstSpam();
    }

    /**
     * The spam check the site has chosen for its forms (silverstripe/spamprotection, a soft dependency). Installed without
     * a choice, for example along with a forms module, it would throw: then the form goes without.
     */
    private function protectAgainstSpam(): void
    {
        $extension = 'SilverStripe\\SpamProtection\\Extension\\FormSpamProtectionExtension';
        $enable = 'enableSpamProtection';
        if (
            class_exists($extension)
            && $this->hasMethod($enable)
            && call_user_func([$extension, 'get_protector']) !== null
        ) {
            call_user_func([$this, $enable]);
        }
    }

    protected function buildFields(Controller $controller): FieldList
    {
        $password = ConfirmedPasswordField::create('Password', _t(self::class . '.Password', 'Password'));
        $password->setRequireStrongPassword(true);
        $password->setAttribute('autocomplete', 'new-password');

        $fields = FieldList::create(
            TextField::create('FirstName', _t(self::class . '.FirstName', 'First name'))
                ->setAttribute('autocomplete', 'given-name'),
            TextField::create('Surname', _t(self::class . '.Surname', 'Last name'))
                ->setAttribute('autocomplete', 'family-name'),
            EmailField::create('Email', _t(self::class . '.Email', 'Email'))
                ->setAttribute('autocomplete', 'email'),
            $password,
            CheckboxField::create('AgreeTerms', $this->agreeTermsLabel())
        );

        if ($this->newsletterOptinVisible()) {
            $fields->push(
                CheckboxField::create('Newsletter', _t(
                    self::class . '.Newsletter',
                    'Email me new products, news and the occasional offer.'
                ))
            );
        }

        $backURL = $controller->getRequest() ? (string) $controller->getRequest()->requestVar('BackURL') : '';
        $fields->push(HiddenField::create('BackURL', '', $backURL));

        return $fields;
    }

    /**
     * Required fields: name + email always; the consent box when consent is required.
     *
     * @return array<int,string>
     */
    protected function requiredFieldNames(): array
    {
        // Password required/match/strength is enforced by ConfirmedPasswordField itself.
        $required = ['FirstName', 'Surname', 'Email'];
        if ($this->consentRequired()) {
            $required[] = 'AgreeTerms';
        }
        return $required;
    }

    /**
     * Consent is required when configured, or whenever a TermsPage is set.
     */
    protected function consentRequired(): bool
    {
        if (AuthConfig::config()->get('consent_required')) {
            return true;
        }
        $termsPage = $this->termsPage();
        return $termsPage !== null;
    }

    protected function termsPage(): ?object
    {
        if (!class_exists(ShopConfigExtension::class)) {
            return null;
        }
        $siteConfig = ShopConfigExtension::current();
        if (!$siteConfig->hasMethod('TermsPage')) {
            return null;
        }
        $page = $siteConfig->TermsPage();
        return ($page && $page->exists()) ? $page : null;
    }

    /**
     * Plain i18n label used by the module's unstyled fallback template; the storefront template
     * renders the richer "Terms & Conditions / Privacy Policy" linked label itself.
     */
    protected function agreeTermsLabel(): string
    {
        return _t(self::class . '.AgreeTerms', 'I agree to the Terms & Conditions and Privacy Policy.');
    }

    protected function newsletterOptinVisible(): bool
    {
        $mode = AuthConfig::config()->get('newsletter_optin');
        if ($mode === 'always') {
            return true;
        }
        if ($mode === 'never') {
            return false;
        }
        // 'auto' — only when silvershop-suite/newsletter is installed.
        return class_exists('SilverShop\\Newsletter\\Model\\NewsletterSubscription');
    }

    /**
     * Create the member, add to the customer group, opt into the newsletter, sign in and redirect.
     *
     * Field-level validation (required fields, email format, password match + strength) has already
     * run and redirected back on failure before this handler is reached. An address that already has an account gets
     * a neutral answer ("check your email") and its owner an email; ShopMemberFactory's duplicate check stays as a
     * fallback.
     *
     * @param array<string,mixed> $data
     */
    public function doRegister(array $data, Form $form): HTTPResponse
    {
        $controller = $this->getController();

        // At most a few attempts per visitor: the form can't be used to try many addresses or to send many emails.
        $limiter = $this->attemptLimiter();
        if (!$limiter->canAccess()) {
            $form->sessionMessage(
                _t(self::class . '.TooManyAttempts', 'Too many attempts. Please try again in a few minutes.'),
                ValidationResult::TYPE_ERROR
            );
            return $controller->redirectBack();
        }
        $limiter->hit();

        // An address that already has an account: the form doesn't say so (it would tell anybody which addresses have
        // one), the owner gets an email to sign in or reset the password.
        $existing = $this->existingMember((string) ($data['Email'] ?? ''));
        if ($existing instanceof Member) {
            ExistingAccountNotice::create()->send($existing);
            $form->sessionMessage(
                _t(
                    self::class . '.CheckYourEmail',
                    'Thanks. We sent an email to {email} with the next step.',
                    ['email' => (string) $existing->Email]
                ),
                ValidationResult::TYPE_GOOD
            );
            return $controller->redirectBack();
        }

        $passwordRaw = $data['Password'] ?? '';
        $password = is_array($passwordRaw) ? (string) ($passwordRaw['_Password'] ?? '') : (string) $passwordRaw;

        $memberData = [
            'FirstName' => (string) ($data['FirstName'] ?? ''),
            'Surname' => (string) ($data['Surname'] ?? ''),
            'Email' => (string) ($data['Email'] ?? ''),
            'Password' => $password,
        ];

        try {
            $member = (new ShopMemberFactory())->create($memberData);
            if ($member instanceof Member) {
                // write() also runs the password policy (EntropyPasswordValidator) + field validators.
                $member->write();
            }
        } catch (ValidationException $exception) {
            $result = $exception->getResult();
            $form->setSessionData($data);
            $form->setSessionValidationResult($result);
            // silvershop/core 6.4 reports these errors on their field (e.g. an email that already has an account).
            // The summary at the top is what gets focus and is announced, so it says there is something to fix.
            if (!$this->hasFormMessage($result)) {
                $form->sessionMessage(
                    _t(self::class . '.CheckFields', 'Please check the field marked below.'),
                    ValidationResult::TYPE_ERROR
                );
            }
            return $controller->redirectBack();
        }

        if (!$member instanceof Member) {
            $form->sessionMessage(
                _t(self::class . '.CreateFailed', 'Sorry, we could not create your account. Please try again.'),
                'bad'
            );
            return $controller->redirectBack();
        }

        $this->addToCustomerGroup($member);

        if (!empty($data['Newsletter'])) {
            $this->subscribeToNewsletter($member);
        }

        $this->extend('onAfterRegister', $member, $data);

        // Sign the new customer in (triggers MemberExtension::onAfterMemberLoggedIn → joins the guest cart).
        Injector::inst()->get(IdentityStore::class)->logIn($member, false, $controller->getRequest());

        return $controller->redirect($this->registeredRedirectTarget());
    }

    protected function addToCustomerGroup(Member $member): void
    {
        if (!class_exists(ShopConfigExtension::class)) {
            return;
        }
        $siteConfig = ShopConfigExtension::current();
        if (!$siteConfig->hasMethod('CustomerGroup')) {
            return;
        }
        $group = $siteConfig->CustomerGroup();
        if ($group && $group->exists()) {
            $member->Groups()->add($group);
        }
    }

    /**
     * Opt the new customer into the newsletter via silvershop-suite/newsletter when installed (soft dependency). Nobody
     * has checked yet that the address is theirs, so not as a member (those are confirmed at once): they get the email to
     * confirm it. The account exists already, so a newsletter that fails never stops the customer.
     */
    protected function subscribeToNewsletter(Member $member): void
    {
        $serviceClass = 'SilverShop\\Newsletter\\Service\\NewsletterService';
        if (!class_exists($serviceClass)) {
            return;
        }
        $service = Injector::inst()->get($serviceClass);
        $subscribe = 'subscribe';
        if (!is_object($service) || !method_exists($service, $subscribe)) {
            return;
        }
        try {
            $subscription = call_user_func([$service, $subscribe], (string) $member->Email, [
                'Source' => 'account',
                'FirstName' => (string) $member->FirstName,
                'Surname' => (string) $member->Surname,
            ]);
            if ($subscription instanceof DataObject && !$subscription->getField('MemberID')) {
                $subscription->setField('MemberID', $member->ID);
                $subscription->write();
            }
        } catch (Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error(
                sprintf('Auth: member %d could not be signed up for the newsletter', $member->ID),
                ['exception' => $e]
            );
        }
    }

    /**
     * BackURL (when a safe site URL) wins; otherwise the AccountPage; otherwise home.
     */
    protected function registeredRedirectTarget(): string
    {
        $backURL = $this->getController()->getBackURL();
        if ($backURL) {
            return $backURL;
        }

        if (class_exists(\SilverShop\Page\AccountPage::class) && \SilverShop\Page\AccountPage::get()->exists()) {
            return (string) \SilverShop\Page\AccountPage::find_link();
        }

        return DBField::create_field('Varchar', '/')->getValue();
    }

    /**
     * The member that already has this email address (the unique identifier field), if any.
     */
    protected function existingMember(string $email): ?Member
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }
        $field = (string) (Member::config()->get('unique_identifier_field') ?: 'Email');

        return Member::get()->filter($field, $email)->first();
    }

    protected function attemptLimiter(): RateLimiter
    {
        $request = $this->getController()->getRequest();
        $ip = $request ? (string) $request->getIP() : '';

        return RateLimiter::create(
            'silvershop-auth-register-' . md5($ip),
            max(1, (int) AuthConfig::config()->get('register_max_attempts')),
            max(1, (int) AuthConfig::config()->get('register_attempt_minutes'))
        );
    }

    /**
     * Whether the result has a message for the form as a whole (not about one field).
     */
    private function hasFormMessage(ValidationResult $result): bool
    {
        foreach ($result->getMessages() as $message) {
            if (empty($message['fieldName'])) {
                return true;
            }
        }

        return false;
    }
}
