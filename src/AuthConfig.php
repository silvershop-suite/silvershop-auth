<?php

declare(strict_types=1);

namespace SilverShop\Auth;

use SilverStripe\Core\Config\Configurable;

/**
 * Behaviour switches for silvershop-suite/auth. Configured in `_config/auth.yml`; override per project
 * in `app/_config/*.yml` under `SilverShop\Auth\AuthConfig`.
 */
class AuthConfig
{
    use Configurable;

    /**
     * Neutralise silverstripe/login-forms so Security renders inside the shop theme (see _config.php).
     * false keeps the stock CMS-styled login screen.
     */
    private static bool $frontend_security = true;

    /**
     * URL segment of the standalone create-account page.
     */
    private static string $register_url_segment = 'register';

    /**
     * Which Security.Authenticators key renders as THE sign-in form (others drop into the slot).
     */
    private static string $primary_authenticator = 'default';

    /**
     * Point default_login_dest / default_reset_password_dest at the AccountPage at runtime
     * when the project has not already set them.
     */
    private static bool $redirect_to_account = true;

    /**
     * Require the AgreeTerms consent checkbox on registration. When true it is always required;
     * when false it is required only if a TermsPage is configured.
     */
    private static bool $consent_required = true;

    /**
     * 'auto' = show the newsletter opt-in only when silvershop-suite/newsletter is installed.
     * 'always' forces it on, 'never' hides it.
     */
    private static string $newsletter_optin = 'auto';

    /**
     * Since 1.0: at most this many create-account attempts per visitor (IP) within `register_attempt_minutes`.
     */
    private static int $register_max_attempts = 10;

    private static int $register_attempt_minutes = 10;

    /**
     * Since 1.0: an address that already has an account gets at most one "you already have an account" email within this many
     * minutes.
     */
    private static int $existing_account_notice_minutes = 60;
}
