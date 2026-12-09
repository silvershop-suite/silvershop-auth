<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Form;

use SilverShop\Auth\AuthConfig;
use SilverShop\Auth\Control\RegisterController;
use SilverShop\Checkout\CheckoutConfig;
use SilverShop\Extension\ShopConfigExtension;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\Group;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\SiteConfig\SiteConfig;

class RegisterFormTest extends SapphireTest
{
    protected $usesDatabase = true;

    private ?RegisterController $controller = null;

    protected function setUp(): void
    {
        parent::setUp();
        CheckoutConfig::config()->set('member_creation_enabled', true);
        AuthConfig::config()->set('consent_required', true);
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

    public function testDuplicateEmailIsRejected(): void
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
        $this->assertNotEmpty($form->getSessionValidationResult(), 'Errors are stored for restoreFormState');
        $fields = array_map(
            static fn (array $message): string => (string) ($message['fieldName'] ?? ''),
            $form->getSessionValidationResult()->getMessages()
        );
        $this->assertContains('', $fields, 'A message for the summary at the top of the form');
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
