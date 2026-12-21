<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace App\Models;

use Blackcube\Webauthn\Models\AbstractPasskey;
use Yiisoft\ActiveRecord\ActiveQueryInterface;

/**
 * Sample passkey of the application: the owner is the userId column of the sample migration. An application whose
 * owners are administrators maps administratorId the same way, one whose identifiers are uuids types it as a string.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class Passkey extends AbstractPasskey
{
    protected int $userId;

    public static function queryByOwnerId(int|string $ownerId): ActiveQueryInterface
    {
        return static::query()
            ->andWhere([
                'userId' => $ownerId,
            ]);
    }

    public function getOwnerId(): int|string
    {
        return $this->userId;
    }

    public function setOwnerId(int|string $ownerId): void
    {
        $this->userId = (int) $ownerId;
    }
}
