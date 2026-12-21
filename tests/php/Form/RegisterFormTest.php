<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Form;

use RuntimeException;
use SilverShop\Auth\AuthConfig;
use SilverShop\Auth\Control\RegisterController;
use SilverShop\Checkout\CheckoutConfig;
use SilverShop\Extension\ShopConfigExtension;
use SilverShop\Newsletter\Model\NewsletterSubscription;
use SilverShop\Newsletter\Service\NewsletterService;
use SilverShop\Auth\Tests\Stub\StubSpamProtector;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\SpamProtection\Extension\FormSpamProtectionExtension;

class RegisterFormTest extends SapphireTest
{
    protected $usesDatabase = true;

    private ?RegisterController $controller = null;

    protected function setUp(): void
    {
        parent::setUp();
        CheckoutConfig::config()->set('member_creation_enabled', true);
        AuthConfig::config()->set('consent_required', true);
        // The attempt and email limits count across tests otherwise.
        Injector::inst()->get(\Psr\SimpleCache\CacheInterface::class . '.RateLimiter')->clear();
        $this->clearEmails();
        $this->logOut();
    }

    protected function tearDown(): void
    {
        if ($this->controller) {
            $this->controller->popCurrent();
            $this->controller = null;
        }
        parent::tearDown();
    }

    private function makeController(): RegisterController
    {
        $request = new HTTPRequest('POST', '/register/RegisterForm');
        $request->setSession(new Session([]));
        $controller = RegisterController::create();
        $controller->setRequest($request);
        $controller->pushCurrent();
        $this->controller = $controller;
        return $controller;
    }

    /**
     * @return array<string,mixed>
     */
    private function validData(string $email = 'mila@example.com'): array
    {
        return [
            'FirstName' => 'Mila',
            'Surname' => 'de Vries',
            'Email' => $email,
            'Password' => ['_Password' => 'Correct-Horse-92', '_ConfirmPassword' => 'Correct-Horse-92'],
            'AgreeTerms' => 1,
        ];
    }

    public function testHappyPathCreatesMemberInGroupLogsInAndRedirects(): void
    {
        $group = Group::create(['Title' => 'Customers']);
        $group->write();
        $siteConfig = SiteConfig::current_site_config();
        if ($siteConfig->hasField('CustomerGroupID') || $siteConfig->hasMethod('CustomerGroup')) {
            $siteConfig->CustomerGroupID = $group->ID;
            $siteConfig->write();
        }

        $controller = $this->makeController();
        $form = $controller->RegisterForm();
        $response = $form->doRegister($this->validData(), $form);

        $member = Member::get()->filter('Email', 'mila@example.com')->first();
        $this->assertInstanceOf(Member::class, $member, 'A member is created');
        $this->assertSame('Mila', $member->FirstName);
        $this->assertTrue($member->inGroup($group), 'New member is added to the customer group');

        $this->assertInstanceOf(HTTPResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode(), 'Redirects after registration');

        $current = Security::getCurrentUser();
        $this->assertNotNull($current, 'The new member is signed in');
        $this->assertSame((int) $member->ID, (int) $current->ID);
    }

    /**
     * An address that already has an account: no duplicate, and the form doesn't say the address has an account (anybody
     * could find out who is a customer). The owner gets an email instead, at most one per hour.
     */
    public function testExistingAddressGetsANeutralAnswerAndTheOwnerAnEmail(): void
    {
        $existing = Member::create(['Email' => 'dup@example.com', 'FirstName' => 'Existing']);
        $existing->write();

        $controller = $this->makeController();
        $form = $controller->RegisterForm();
        $response = $form->doRegister($this->validData('dup@example.com'), $form);

        $this->assertSame(
            1,
            Member::get()->filter('Email', 'dup@example.com')->count(),
            'No duplicate member is created'
        );
        $this->assertInstanceOf(HTTPResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode(), 'Redirects back to the form');
        $messages = $form->getSessionValidationResult()->getMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('good', $messages[0]['messageType'] ?? '');
        $this->assertStringContainsString('We sent an email to dup@example.com', (string) $messages[0]['message']);
        $this->assertStringNotContainsString('already', strtolower((string) $messages[0]['message']));
        $this->assertNull(Security::getCurrentUser(), 'Nobody is signed in');
        $this->assertEmailSent('dup@example.com', null, '/already have an account/');

        $this->clearEmails();
        $form->doRegister($this->validData('dup@example.com'), $form);
        $this->assertNull($this->findEmail('dup@example.com'), 'At most one email per hour to the same address');
    }

    /**
     * The box for the newsletter: the address isn't confirmed yet, so they get the email to confirm it.
     */
    public function testTheNewsletterBoxAsksToConfirmTheAddress(): void
    {
        $form = $this->makeController()->RegisterForm();
        $this->assertNotNull($form->Fields()->dataFieldByName('Newsletter'), 'the module is installed');
        $form->doRegister($this->validData() + ['Newsletter' => '1'], $form);

        $member = Security::getCurrentUser();
        $this->assertNotNull($member, 'signed in');
        $subscription = NewsletterSubscription::get()->filter('Email', 'mila@example.com')->first();
        $this->assertInstanceOf(NewsletterSubscription::class, $subscription);
        $this->assertSame(NewsletterSubscription::STATUS_PENDING, $subscription->Status);
        $this->assertSame('account', $subscription->Source);
        $this->assertSame((int) $member->ID, (int) $subscription->MemberID);
        $this->assertNotNull($this->findEmail('mila@example.com'), 'the email to confirm');
    }

    /**
     * silverstripe/spamprotection often comes along with a forms module: without a chosen service it used to break this
     * page and the sign-in page.
     */
    public function testSpamProtectionOnlyWhenTheSiteChoseOne(): void
    {
        $form = $this->makeController()->RegisterForm();
        $this->assertTrue($form->hasMethod('enableSpamProtection'), 'the module is installed');
        $this->assertNull($form->Fields()->dataFieldByName('Captcha'));

        FormSpamProtectionExtension::config()->set('default_spam_protector', StubSpamProtector::class);
        $form = $this->makeController()->RegisterForm();
        $this->assertNotNull($form->Fields()->dataFieldByName('Captcha'));
    }

    public function testANewsletterThatFailsDoesNotStopTheCustomer(): void
    {
        Injector::inst()->registerService(new class {
            public function subscribe(): never
            {
                throw new RuntimeException('down');
            }
        }, NewsletterService::class);
        $form = $this->makeController()->RegisterForm();
        $response = $form->doRegister($this->validData() + ['Newsletter' => '1'], $form);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('mila@example.com', Security::getCurrentUser()?->Email);
    }

    /**
     * At most a few attempts per visitor: no new account and no email after the limit.
     */
    public function testTooManyAttemptsAreRefused(): void
    {
        AuthConfig::config()->set('register_max_attempts', 2);
        $existing = Member::create(['Email' => 'dup@example.com', 'FirstName' => 'Existing']);
        $existing->write();
        $controller = $this->makeController();
        $form = $controller->RegisterForm();

        $form->doRegister($this->validData('dup@example.com'), $form);
        $form->doRegister($this->validData('dup@example.com'), $form);
        $form->doRegister($this->validData('new@example.com'), $form);

        $this->assertNull(Member::get()->filter('Email', 'new@example.com')->first(), 'The third attempt is refused');
        $texts = array_map(
            static fn (array $message): string => (string) ($message['message'] ?? ''),
            $form->getSessionValidationResult()->getMessages()
        );
        $this->assertStringContainsString('Too many attempts', implode(' ', $texts));
    }

    public function testWeakPasswordFailsFieldValidation(): void
    {
        $controller = $this->makeController();
        $form = $controller->RegisterForm();

        $password = $form->Fields()->dataFieldByName('Password');
        $password->setValue(['_Password' => 'abc', '_ConfirmPassword' => 'abc']);
        $result = $password->validate();

        $this->assertFalse($result->isValid(), 'A weak password fails the strength requirement');
    }

    public function testTermsRequiredWhenConsentRequired(): void
    {
        AuthConfig::config()->set('consent_required', true);
        $controller = $this->makeController();
        $form = $controller->RegisterForm();

        $this->assertTrue(
            $form->getValidator()->fieldIsRequired('AgreeTerms'),
            'AgreeTerms is required when consent_required is on'
        );
    }

    public function testTermsOptionalWhenConsentNotRequiredAndNoTermsPage(): void
    {
        AuthConfig::config()->set('consent_required', false);
        // Ensure there is no TermsPage.
        $siteConfig = ShopConfigExtension::current();
        if ($siteConfig->hasField('TermsPageID')) {
            $siteConfig->TermsPageID = 0;
            $siteConfig->write();
        }

        $controller = $this->makeController();
        $form = $controller->RegisterForm();

        $this->assertFalse(
            $form->getValidator()->fieldIsRequired('AgreeTerms'),
            'AgreeTerms is optional when consent is not required and no TermsPage exists'
        );
    }
}
