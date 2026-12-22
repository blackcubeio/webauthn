<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Support;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\PasskeyChallenges;

/**
 * The challenges of the tests: the reference ceremonies were signed on fixed challenges, so the tests keep those in
 * the store of the challenges, where the package would have drawn them at random.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class ReferencePasskeyChallenges extends PasskeyChallenges
{
    public function keep(
        string $challenge,
        ChallengePurpose $challengePurpose,
        int|string|null $userId = null,
        ?string $userHandle = null,
    ): void {
        $this->keepChallenge($challenge, $challengePurpose, $userId, $userHandle);
    }
}
