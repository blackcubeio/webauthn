<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Models;

use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use DateTimeImmutable;
use Yiisoft\ActiveRecord\ActiveRecord;
use Yiisoft\ActiveRecord\Event\Handler\DefaultDateTimeOnInsert;
use Yiisoft\ActiveRecord\Event\Handler\SetDateTimeOnUpdate;
use Yiisoft\ActiveRecord\Trait\EventsTrait;

/**
 * An enrolled passkey, stored in the passkeys table (samples/Migrations). Everything is here but the owner: the
 * application extends this class and implements getOwnerId(), setOwnerId() and queryByOwnerId() on its own column.
 *
 * The values are kept as the JSON contract carries them: credential identifier, public key and user handle in
 * base64url, transports separated by commas. The dates are set on the properties, so they hold in the child class.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
abstract class AbstractPasskey extends ActiveRecord implements PasskeyInterface
{
    use EventsTrait;

    protected string $id;
    protected string $name = '';
    protected string $type = '';
    protected string $attestationType = '';
    protected ?string $aaguid = null;
    protected string $credentialPublicKey = '';
    protected string $userHandle = '';
    protected int $counter = 0;
    protected string $transports = '';
    protected bool $active = true;
    #[DefaultDateTimeOnInsert]
    protected ?DateTimeImmutable $dateCreate = null;
    #[DefaultDateTimeOnInsert]
    #[SetDateTimeOnUpdate]
    protected ?DateTimeImmutable $dateUpdate = null;

    public static function getById(string $id): ?static
    {
        $passkey = null;
        $foundPasskey = static::query()
            ->andWhere([
                'id' => $id,
            ])
            ->one();
        if ($foundPasskey instanceof static) {
            $passkey = $foundPasskey;
        }

        return $passkey;
    }

    public function tableName(): string
    {
        return '{{%passkeys}}';
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function getAttestationType(): string
    {
        return $this->attestationType;
    }

    public function setAttestationType(string $attestationType): void
    {
        $this->attestationType = $attestationType;
    }

    public function getAaguid(): ?string
    {
        return $this->aaguid;
    }

    public function setAaguid(?string $aaguid): void
    {
        $this->aaguid = $aaguid;
    }

    public function getCredentialPublicKey(): string
    {
        return $this->credentialPublicKey;
    }

    public function setCredentialPublicKey(string $credentialPublicKey): void
    {
        $this->credentialPublicKey = $credentialPublicKey;
    }

    public function getUserHandle(): string
    {
        return $this->userHandle;
    }

    public function setUserHandle(string $userHandle): void
    {
        $this->userHandle = $userHandle;
    }

    public function getCounter(): int
    {
        return $this->counter;
    }

    public function setCounter(int $counter): void
    {
        $this->counter = $counter;
    }

    public function getTransports(): string
    {
        return $this->transports;
    }

    public function setTransports(string $transports): void
    {
        $this->transports = $transports;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getDateCreate(): ?DateTimeImmutable
    {
        return $this->dateCreate;
    }

    public function getDateUpdate(): ?DateTimeImmutable
    {
        return $this->dateUpdate;
    }
}
