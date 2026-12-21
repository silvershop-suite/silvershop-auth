<?php

declare(strict_types=1);

namespace SilverShop\Auth\Tests\Stub;

use SilverStripe\Dev\TestOnly;
use SilverStripe\Forms\TextField;
use SilverStripe\SpamProtection\SpamProtector;

/**
 * A spam check of the site's own: one extra field.
 */
class StubSpamProtector implements SpamProtector, TestOnly
{
    public function getFormField($name = null, $title = null, $value = null)
    {
        return TextField::create($name ?: 'Captcha', $title, $value);
    }

    public function setFieldMapping($fieldMapping)
    {
    }
}
