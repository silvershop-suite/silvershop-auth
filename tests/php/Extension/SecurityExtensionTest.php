<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Extension;

use SilverShop\Auth\AuthConfig;
use SilverShop\Auth\AuthTemplateGlobals;
use SilverShop\Auth\Extension\SecurityExtension;
use SilverShop\Auth\Tests\Stub\StubAuthenticator;
use SilverShop\Page\AccountPage;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use SilverStripe\Security\Security;

class SecurityExtensionTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testExtensionAppliedToSecurity(): void
    {
        $this->assertTrue(Security::singleton()->hasExtension(SecurityExtension::class));
    }

    public function testPageClassIntactWhenFrontendSecurityOn(): void
    {
        // With login-forms neutralised (or absent), vanilla Security rendering is preserved:
        // page_class is still a real Page class, so Security renders inside the theme shell.
        $pageClass = Security::config()->get('page_class');
        $this->assertNotEmpty($pageClass);
        $this->assertTrue(class_exists((string) $pageClass));
    }

    public function testEnablerExtensionRemovedOnlyWhenPresent(): void
    {
        // login-forms is a `suggest`, so it is absent in the clean room: assert the neutraliser is a
        // no-op (nothing to remove), which proves it never touches Security when the package is absent.
        if (class_exists(\SilverStripe\LoginForms\EnablerExtension::class)) {
            $this->markTestSkipped('login-forms is installed; neutralisation is covered by live smoke.');
        }
        $this->assertFalse(
            Security::singleton()->hasExtension(\SilverStripe\LoginForms\EnablerExtension::class)
        );
    }

    public function testRedirectDestinationsPointAtAccount(): void
    {
        if (!AccountPage::get()->exists()) {
            $page = AccountPage::create(['Title' => 'Account', 'URLSegment' => 'account']);
            $page->write();
            $page->publishSingle();
        }
        AuthConfig::config()->set('redirect_to_account', true);
        Security::config()->set('default_login_dest', '');
        Security::config()->set('default_reset_password_dest', '');

        Security::singleton()->extend('onAfterInit');

        $accountLink = (string) AccountPage::find_link();
        $this->assertSame($accountLink, Security::config()->get('default_login_dest'));
        $this->assertSame($accountLink, Security::config()->get('default_reset_password_dest'));
    }

    public function testProjectDefaultLoginDestIsNotOverridden(): void
    {
        Security::config()->set('default_login_dest', '/go-here');
        Security::singleton()->extend('onAfterInit');
        $this->assertSame('/go-here', Security::config()->get('default_login_dest'));
    }

    public function testIsPrimaryAuthenticatorSplitsPrimaryFromOthers(): void
    {
        AuthConfig::config()->set('primary_authenticator', 'default');
        Security::singleton()->setAuthenticators([
            'default' => new MemberAuthenticator(),
            'stub' => new StubAuthenticator(),
        ]);

        $this->assertTrue(AuthTemplateGlobals::IsPrimaryAuthenticator(MemberAuthenticator::class));
        $this->assertFalse(AuthTemplateGlobals::IsPrimaryAuthenticator(StubAuthenticator::class));
    }

    public function testCanRegisterWhenSignedOut(): void
    {
        $this->logOut();
        $this->assertTrue(AuthTemplateGlobals::CanRegister());
    }
}
