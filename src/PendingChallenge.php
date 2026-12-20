<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

/**
 * A challenge taken back from where it waited: the user who enrols, or nobody for a login.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PendingChallenge
{
    public function __construct(
        protected readonly int|string|null $userId,
    ) {
    }

    public function getUserId(): int|string|null
    {
        return $this->userId;
    }
}
