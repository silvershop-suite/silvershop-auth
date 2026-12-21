<?php

declare(strict_types=1);

namespace SilverShop\Auth\Extension;

use SilverShop\Auth\Control\RegisterController;
use SilverStripe\Control\Director;
use SilverStripe\Core\Extension;

/**
 * The create-account page at the address of `AuthConfig.register_url_segment`.
 *
 * @extends Extension<Director>
 */
class DirectorExtension extends Extension
{
    /**
     * Before the other rules: the CMS has one that takes every address.
     *
     * @param array<string, mixed> $rules
     */
    protected function updateRules(array &$rules): void
    {
        $rules = [RegisterController::segment() . '//$Action/$ID' => RegisterController::class] + $rules;
    }
}
