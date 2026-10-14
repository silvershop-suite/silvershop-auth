<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Extension;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Security\MemberAuthenticator\LogoutHandler;
use SilverStripe\Security\Security;

class LogoutHandlerExtensionTest extends SapphireTest
{
    private ?Security $securityController = null;
    private ?HTTPRequest $request = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->request = new HTTPRequest('GET', '/');
        $this->request->setSession(new Session([]));
        // setSessionMessage writes to Security::singleton()->getRequest()->getSession(); give the
        // singleton our request (and push a controller) so it resolves to the session we assert on.
        Security::singleton()->setRequest($this->request);
        $this->securityController = Security::create();
        $this->securityController->setRequest($this->request);
        $this->securityController->pushCurrent();
    }

    protected function tearDown(): void
    {
        if ($this->securityController) {
            $this->securityController->popCurrent();
            $this->securityController = null;
        }
        parent::tearDown();
    }

    public function testAfterLogoutSetsFriendlyGoodMessage(): void
    {
        $handler = LogoutHandler::create();
        $handler->extend('afterLogout');

        $session = $this->request->getSession();
        $this->assertNotEmpty($session->get('Security.Message.message'), 'A sign-out message is set');
        $this->assertSame(
            ValidationResult::TYPE_GOOD,
            $session->get('Security.Message.type'),
            'The sign-out message is a success/good notice'
        );
    }
}
