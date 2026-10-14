<?php

declare(strict_types=1);

namespace SilverShop\Auth\Extension;

use SilverStripe\Core\Extension;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Security\Security;

/**
 * Applied to {@link \SilverStripe\Security\MemberAuthenticator\LogoutHandler}. Core sets no message
 * on a successful sign-out; this adds a friendly "You're signed out" confirmation that the login
 * page then renders as a success notice.
 *
 * `afterLogout()` only fires when the sign-out succeeded (no current user remains).
 *
 * @extends Extension<\SilverStripe\Security\MemberAuthenticator\LogoutHandler>
 */
class LogoutHandlerExtension extends Extension
{
    public function afterLogout(): void
    {
        Security::singleton()->setSessionMessage(
            _t(self::class . '.SignedOut', "You're signed out. See you soon."),
            ValidationResult::TYPE_GOOD
        );
    }
}
