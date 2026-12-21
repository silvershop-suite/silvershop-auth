<?php

declare(strict_types=1);

namespace SilverShop\Auth\Control;

use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Security\LogoutForm;
use SilverStripe\Security\MemberAuthenticator\LogoutHandler;
use SilverStripe\Security\Security;

/**
 * After signing out: the sign-in page, which says "You're signed out". Core goes back to the page the customer came from.
 * From the account that is a page that asks to sign in again ("That page is secured"), and no other page shows the message.
 * A link that says where to go itself (`BackURL`, such as the CMS's own) keeps doing that.
 *
 * The sign-in page hears it from its address: signing out ends the session, and a message in it with that.
 */
class CustomerLogoutHandler extends LogoutHandler
{
    public const SIGNED_OUT = 'signedout';

    /**
     * @return LogoutForm
     */
    public function logoutForm()
    {
        $form = parent::logoutForm();
        if (!$this->getBackURL()) {
            $form->Fields()->dataFieldByName('BackURL')?->setValue('');
        }

        return $form;
    }

    /**
     * @return HTTPResponse
     */
    protected function redirectAfterLogout()
    {
        return $this->redirect(
            $this->getBackURL() ?: Controller::join_links(Security::login_url(), '?' . self::SIGNED_OUT . '=1')
        );
    }
}
