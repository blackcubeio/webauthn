<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Support;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\PasskeyChallenges;

/**
 * The challenges of the tests: the reference ceremonies were signed on fixed challenges, so the tests keep those in
 * the cache, where the package would have drawn them at random.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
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
        $this->cache->psr()->set($this->buildCacheKey($challenge, $challengePurpose), [
            'userId' => $userId,
            'userHandle' => $userHandle,
        ], $this->webauthnConfig->getChallengeTtl());
    }
}
