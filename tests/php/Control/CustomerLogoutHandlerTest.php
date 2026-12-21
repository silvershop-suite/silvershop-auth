<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Control;

use SilverStripe\Control\HTTPResponse;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\Security\MemberAuthenticator\MemberAuthenticator;
use SilverStripe\Security\SecurityToken;

/**
 * Signing out ends on the sign-in page with "You're signed out", unless the link says where to go.
 */
class CustomerLogoutHandlerTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->autoFollowRedirection = false;
        SecurityToken::enable();
        $this->logInWithPermission('CUSTOMER');
    }

    protected function tearDown(): void
    {
        SecurityToken::disable();
        parent::tearDown();
    }

    public function testTheConfirmationPageDoesNotSendThemBackToTheAccount(): void
    {
        $body = (string) $this->get('Security/logout', null, ['Referer' => '/account'])->getBody();

        $this->assertMatchesRegularExpression('#<form[^>]*LogoutForm#', $body);
        $this->assertDoesNotMatchRegularExpression('#name="BackURL"[^>]*value="[^"]*account#', $body);
    }

    public function testTheSignInPageSaysTheyAreSignedOut(): void
    {
        $address = $this->signOut([]);
        $this->assertStringContainsString('Security/login', $address);
        // Signing out ends the session: the message can't depend on it.
        $this->session()->clearAll();
        $this->logOut();

        $this->assertStringContainsString('signed out. See you soon.', (string) $this->get($address)->getBody());
        $this->assertStringNotContainsString('See you soon.', (string) $this->get('Security/login')->getBody());
    }

    public function testARefusedSignInShowsOnlyThat(): void
    {
        $address = $this->signOut([]);
        $this->logOut();
        $this->get($address);
        $this->autoFollowRedirection = true;
        SecurityToken::disable();
        $data = ['Email' => 'nobody@example.com', 'Password' => 'x', 'AuthenticationMethod' => MemberAuthenticator::class];
        $body = (string) $this->submitForm('MemberLoginForm_LoginForm', null, $data)->getBody();

        $this->assertMatchesRegularExpression('#match our records#', $body);
        $this->assertStringNotContainsString('See you soon.', $body);
    }

    public function testALinkThatSaysWhereToGoIsFollowed(): void
    {
        $this->assertStringEndsWith('/some-page', $this->signOut(['BackURL' => '/some-page']));
    }

    public function testNeverToAnotherSite(): void
    {
        $this->assertStringContainsString('Security/login', $this->signOut(['BackURL' => 'https://example.com/']));
    }

    /**
     * @param array<string, string> $data
     */
    private function signOut(array $data): string
    {
        $token = SecurityToken::inst();
        $this->session()->set($token->getName(), 'test-token');
        $response = $this->get('Security/logout?' . http_build_query($data + [$token->getName() => 'test-token']));
        $this->assertInstanceOf(HTTPResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());

        return (string) $response->getHeader('Location');
    }
}
