<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Control;

use SilverShop\Auth\Control\RegisterController;
use SilverShop\Checkout\CheckoutConfig;
use SilverShop\Page\AccountPage;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

class RegisterControllerTest extends FunctionalTest
{
    protected $usesDatabase = true;

    public function testRegisterFormHasExpectedFields(): void
    {
        $form = RegisterController::create()->RegisterForm();
        $fields = $form->Fields();

        foreach (['FirstName', 'Surname', 'Email', 'Password', 'AgreeTerms', 'BackURL'] as $name) {
            $this->assertNotNull(
                $fields->dataFieldByName($name),
                "RegisterForm has a {$name} field"
            );
        }
        $this->assertNotNull($form->Actions()->fieldByName('action_doRegister'), 'Has a doRegister action');
    }

    public function testReturns404WhenMemberCreationDisabled(): void
    {
        $this->logOut();
        CheckoutConfig::config()->set('member_creation_enabled', false);

        $response = $this->get('register');
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testRedirectsToAccountWhenAlreadySignedIn(): void
    {
        if (!AccountPage::get()->exists()) {
            $page = AccountPage::create(['Title' => 'Account', 'URLSegment' => 'account']);
            $page->write();
            $page->publishSingle();
        }
        CheckoutConfig::config()->set('member_creation_enabled', true);

        $member = Member::create(['Email' => 'in@example.com', 'FirstName' => 'In']);
        $member->write();
        Security::setCurrentUser($member);

        // Call index() directly: FunctionalTest::get() dispatches through a separate session, so a
        // logged-in user set here would not carry into it. The controller logic is what we assert.
        $controller = RegisterController::create();
        $request = new HTTPRequest('GET', '/register');
        $request->setSession(new Session([]));
        $controller->setRequest($request);
        $controller->setResponse(HTTPResponse::create());

        $response = $controller->index($request);
        $this->assertInstanceOf(HTTPResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());

        Security::setCurrentUser(null);
    }
}
