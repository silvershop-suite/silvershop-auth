<?php

declare(strict_types=1);

namespace SilverShop\Auth;

use SilverShop\Auth\Control\RegisterController;
use SilverShop\Checkout\Checkout;
use SilverStripe\Forms\Form;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use SilverStripe\Security\Security;
use SilverStripe\View\TemplateGlobalProvider;

/**
 * Exposes the auth seams to EVERY template scope as globals.
 *
 * The login screen renders in the scope of a throwaway holder {@link \PageController} that
 * {@link Security::renderWrappedController()} customises with only the `Form`/`Title`/`Message`
 * fragments — so an {@link \SilverShop\Auth\Extension\SecurityExtension} method on `Security` is
 * NOT in that scope. Registering these as template globals makes `$RegisterForm`, `$CanRegister`,
 * `$LoginAlternatives` and `$IsPrimaryAuthenticator(...)` resolvable there (and anywhere else).
 */
class AuthTemplateGlobals implements TemplateGlobalProvider
{
    public static function get_template_global_variables(): array
    {
        return [
            'RegisterForm' => 'RegisterForm',
            'RegisterLink' => 'RegisterLink',
            'CanRegister' => 'CanRegister',
            'LoginAlternatives' => 'LoginAlternatives',
            'IsPrimaryAuthenticator' => 'IsPrimaryAuthenticator',
        ];
    }

    /**
     * The customer registration form, owned by {@link RegisterController} so its action posts to
     * `register/RegisterForm` (same form name on /register and in the login page's second panel,
     * so a failed submit restores onto whichever page it came from).
     */
    public static function RegisterForm(): Form
    {
        return RegisterController::singleton()->RegisterForm();
    }

    public static function RegisterLink(): string
    {
        return RegisterController::singleton()->Link();
    }

    /**
     * Registration is offered when membership creation is enabled and nobody is signed in.
     */
    public static function CanRegister(): bool
    {
        return Checkout::member_creation_enabled() && !Security::getCurrentUser();
    }

    /**
     * Authenticator-agnostic seam for link-style sign-in methods (magic link, passkey, …).
     * Modules add rows via `updateLoginAlternatives($list)` on `Security`.
     *
     * @return ArrayList<\SilverStripe\Model\ArrayData>
     */
    public static function LoginAlternatives(): ArrayList
    {
        $list = ArrayList::create();
        Security::singleton()->extend('updateLoginAlternatives', $list);
        return $list;
    }

    /**
     * Is the given authenticator class the configured primary one (the form, not the slot)?
     * Resolves the `primary_authenticator` config key → class via the registered authenticators,
     * so MFA's drop-in replacement of the `default` key is picked up without hard-coding a class.
     */
    public static function IsPrimaryAuthenticator(string $class): bool
    {
        $class = ltrim($class, '\\');
        $key = AuthConfig::config()->get('primary_authenticator');
        $authenticators = Security::singleton()->getAuthenticators();

        if (!isset($authenticators[$key])) {
            // No such key registered: treat the stock MemberAuthenticator as primary.
            return is_a($class, MemberAuthenticator::class, true);
        }

        return get_class($authenticators[$key]) === $class;
    }
}
