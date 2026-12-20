<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Interfaces;

use DateTimeImmutable;
use Yiisoft\ActiveRecord\ActiveQueryInterface;
use Yiisoft\ActiveRecord\ActiveRecordInterface;

/**
 * An enrolled passkey, as the package reads and writes it. AbstractPasskey implements everything but the owner: the
 * application extends it and maps the owner on its own column (userId, administratorId...), with its own type.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
interface PasskeyInterface extends ActiveRecordInterface
{
    /**
     * The passkey with this credential identifier, null when there is none.
     */
    public static function getById(string $id): ?static;

    /**
     * The passkeys of this owner.
     */
    public static function queryByOwnerId(int|string $ownerId): ActiveQueryInterface;

    public function getOwnerId(): int|string;

    public function setOwnerId(int|string $ownerId): void;

    public function getId(): string;

    public function setId(string $id): void;

    public function getName(): string;

    public function setName(string $name): void;

    public function getType(): string;

    public function setType(string $type): void;

    public function getAttestationType(): string;

    public function setAttestationType(string $attestationType): void;

    public function getAaguid(): ?string;

    public function setAaguid(?string $aaguid): void;

    public function getCredentialPublicKey(): string;

    public function setCredentialPublicKey(string $credentialPublicKey): void;

    public function getUserHandle(): string;

    public function setUserHandle(string $userHandle): void;

    public function getCounter(): int;

    public function setCounter(int $counter): void;

    public function getTransports(): string;

    public function setTransports(string $transports): void;

    public function isActive(): bool;

    public function setActive(bool $active): void;

    public function getDateCreate(): ?DateTimeImmutable;

    public function getDateUpdate(): ?DateTimeImmutable;
}
