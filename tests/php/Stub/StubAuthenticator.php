<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Stub;

use SilverStripe\Dev\TestOnly;

/**
 * A stand-in "second authenticator" for IsPrimaryAuthenticator tests. IsPrimaryAuthenticator only
 * reads get_class() off the registered authenticators, so this needs no real Authenticator behaviour.
 */
class StubAuthenticator implements TestOnly
{
}
