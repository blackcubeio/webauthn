<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace App\Services;

use App\Models\Passkey;
use Blackcube\Webauthn\AbstractPasskeyCeremonies;

/**
 * Sample passkey ceremonies of the application: its handlers call them, each in its own route, and its middleware
 * verifies the logins with them.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyCeremonies extends AbstractPasskeyCeremonies
{
    protected function getPasskeyClass(): string
    {
        return Passkey::class;
    }
}
