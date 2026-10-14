<?php

declare(strict_types=1);

namespace SilverShop\Auth\Extension;

use SilverShop\Auth\AuthTemplateGlobals;
use SilverShop\Auth\AuthConfig;
use SilverShop\Page\AccountPage;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\Form;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Security\CMSSecurity;
use SilverStripe\Security\Security;

/**
 * Applied to {@link Security} (NOT CMSSecurity — the CMS login keeps its own flow).
 *
 *  - points `default_login_dest` / `default_reset_password_dest` at the storefront AccountPage at
 *    runtime, so a customer with no BackURL lands on their account rather than the home page;
 *  - re-exposes the registration + alternatives seams as instance methods (the reliable path to
 *    templates is {@link AuthTemplateGlobals}, but these let Security's own fallback template and
 *    tests reach the same logic).
 *
 * @extends Extension<Security>
 */
class SecurityExtension extends Extension
{
    /**
     * Pre-login event (fires inside Security::login()). Also the hook the plan names for the
     * post-login redirect destination.
     */
    public function onBeforeSecurityLogin(): void
    {
        $this->applyAccountRedirectDests();
    }

    /**
     * Fires for every Security action (login, lostpassword, changepassword, …) so the reset-password
     * redirect destination is in place even when the customer never passed through login() this request.
     */
    public function onAfterInit(): void
    {
        $this->applyAccountRedirectDests();
    }

    /**
     * Set the login + reset-password destinations to the AccountPage when the project has not
     * configured them. No-op for the CMS login, when disabled, or when there is no AccountPage.
     */
    protected function applyAccountRedirectDests(): void
    {
        if ($this->getOwner() instanceof CMSSecurity) {
            return;
        }
        if (!AuthConfig::config()->get('redirect_to_account')) {
            return;
        }

        $accountLink = $this->accountLink();
        if ($accountLink === null) {
            return;
        }

        if (!Security::config()->get('default_login_dest')) {
            Config::modify()->set(Security::class, 'default_login_dest', $accountLink);
        }
        if (!Security::config()->get('default_reset_password_dest')) {
            Config::modify()->set(Security::class, 'default_reset_password_dest', $accountLink);
        }
    }

    /**
     * AccountPage::find_link() E_USER_ERRORs when no account page exists, so guard it.
     */
    protected function accountLink(): ?string
    {
        if (!class_exists(AccountPage::class)) {
            return null;
        }
        if (!AccountPage::get()->exists()) {
            return null;
        }
        return (string) AccountPage::find_link();
    }

    public function RegisterForm(): Form
    {
        return AuthTemplateGlobals::RegisterForm();
    }

    public function RegisterLink(): string
    {
        return AuthTemplateGlobals::RegisterLink();
    }

    public function CanRegister(): bool
    {
        return AuthTemplateGlobals::CanRegister();
    }

    /**
     * @return ArrayList<\SilverStripe\Model\ArrayData>
     */
    public function LoginAlternatives(): ArrayList
    {
        return AuthTemplateGlobals::LoginAlternatives();
    }

    public function IsPrimaryAuthenticator(string $class): bool
    {
        return AuthTemplateGlobals::IsPrimaryAuthenticator($class);
    }
}
