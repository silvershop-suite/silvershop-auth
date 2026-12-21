<?php

declare(strict_types=1);

namespace SilverShop\Auth\Service;

use Psr\Log\LoggerInterface;
use SilverShop\Auth\AuthConfig;
use SilverShop\Checkout\ShopEmailSender;
use SilverStripe\Control\Director;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Cache\RateLimiter;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;
use SilverStripe\SiteConfig\SiteConfig;
use Throwable;

/**
 * Someone tried to create an account with an email address that already has one. The form doesn't say so (that would tell
 * anybody which addresses have an account); this email tells the owner instead, with a link to sign in and one to reset the
 * password. At most one per address within `AuthConfig.existing_account_notice_minutes`, so the form can't flood an inbox.
 */
class ExistingAccountNotice
{
    use Injectable;
    use ShopEmailSender;

    /**
     * Sends the email when the address hasn't had one recently. Never throws: the visitor sees the same answer either way.
     */
    public function send(Member $member): bool
    {
        $minutes = (int) AuthConfig::config()->get('existing_account_notice_minutes');
        $key = 'silvershop-auth-existing-' . md5(strtolower((string) $member->Email));
        $limiter = RateLimiter::create($key, 1, max(1, $minutes));
        if (!$limiter->canAccess()) {
            return false;
        }
        $limiter->hit();

        try {
            $email = Email::create()
                ->setHTMLTemplate('SilverShop/Auth/Email/ExistingAccountEmail')
                ->setPlainTemplate('SilverShop/Auth/Email/ExistingAccountEmailPlain')
                ->setData([
                    'Member' => $member,
                    'SiteConfig' => SiteConfig::current_site_config(),
                    'LoginLink' => Director::absoluteURL((string) Security::login_url()),
                    'LostPasswordLink' => Director::absoluteURL((string) Security::lost_password_url()),
                ])
                ->setTo((string) $member->Email)
                ->setFrom($this->senderEmail(), $this->senderName())
                ->setSubject(_t(self::class . '.Subject', 'You already have an account'));
            $email->getHeaders()->addTextHeader('X-SilverShop-Notification-Key', 'auth.existing_account');
            $email->send();

            return true;
        } catch (Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error(
                sprintf('Auth: the "you already have an account" email to member %d could not be sent', $member->ID),
                ['exception' => $e]
            );

            return false;
        }
    }
}
