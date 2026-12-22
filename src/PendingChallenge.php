<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

/**
 * A challenge taken back from where it waited: the user who enrols and the user handle the options gave the
 * authenticator, or nobody for a login.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PendingChallenge
{
    public function __construct(
        protected readonly int|string|null $userId,
        protected readonly ?string $userHandle = null,
    ) {
    }

    public function getUserId(): int|string|null
    {
        return $this->userId;
    }

    /**
     * The user handle of an enrolment, base64url, as the authenticator keeps it: the passkey stores it.
     */
    public function getUserHandle(): ?string
    {
        return $this->userHandle;
    }
}
