<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Enums;

/**
 * What a challenge is issued for: a registration challenge logs nobody in, and a login challenge enrols no key.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
enum ChallengePurpose: string
{
    case Enrol = 'enrol';
    case Login = 'login';
}
