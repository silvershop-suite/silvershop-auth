<?php

/**
 * silvershop-suite/auth: keeps silverstripe/login-forms from taking over the sign-in pages.
 *
 * silverstripe/login-forms adds an EnablerExtension to Security that, for every Security action,
 * swaps the theme list for its own CMS-styled theme and removes Security::page_class — so the
 * storefront theme can never render the sign-in / lost-password / etc. screens.
 *
 * Removing that extension at boot (guarded by class_exists so it is a no-op when login-forms is
 * absent, and by the frontend_security flag so a site can opt back into the CMS login) restores
 * vanilla Security rendering: the themes are untouched and page_class stays Page, so Security
 * renders inside the shop theme's Page.ss. It stays compatible with silverstripe/mfa, which
 * hard-requires login-forms: the package stays installed, just inert.
 */

use SilverShop\Auth\AuthConfig;
use SilverStripe\LoginForms\EnablerExtension;
use SilverStripe\Security\Security;

if (class_exists(EnablerExtension::class) && AuthConfig::config()->get('frontend_security')) {
    Security::remove_extension(EnablerExtension::class);
}
