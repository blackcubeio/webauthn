<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Models;

use DateTimeImmutable;
use Yiisoft\ActiveRecord\ActiveRecord;
use Yiisoft\ActiveRecord\Event\Handler\DefaultDateTimeOnInsert;
use Yiisoft\ActiveRecord\Event\Handler\SetDateTimeOnUpdate;
use Yiisoft\ActiveRecord\Trait\EventsTrait;

/**
 * An authenticator model of the AAGUID registry, stored in the passkeyDevices table (samples/Migrations) by the
 * command webauthn:refreshDevices. The icons are the names of the files the command wrote, null when the registry
 * has none: the application serves them from the directory it gave the command.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyDevice extends ActiveRecord
{
    use EventsTrait;

    protected string $aaguid;
    protected string $name = '';
    protected ?string $iconLight = null;
    protected ?string $iconDark = null;
    #[DefaultDateTimeOnInsert]
    protected ?DateTimeImmutable $dateCreate = null;
    #[DefaultDateTimeOnInsert]
    #[SetDateTimeOnUpdate]
    protected ?DateTimeImmutable $dateUpdate = null;

    public static function getByAaguid(string $aaguid): ?static
    {
        $passkeyDevice = null;
        $foundPasskeyDevice = static::query()
            ->andWhere([
                'aaguid' => $aaguid,
            ])
            ->one();
        if ($foundPasskeyDevice instanceof static) {
            $passkeyDevice = $foundPasskeyDevice;
        }

        return $passkeyDevice;
    }

    public function tableName(): string
    {
        return '{{%passkeyDevices}}';
    }

    public function getAaguid(): string
    {
        return $this->aaguid;
    }

    public function setAaguid(string $aaguid): void
    {
        $this->aaguid = $aaguid;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getIconLight(): ?string
    {
        return $this->iconLight;
    }

    public function setIconLight(?string $iconLight): void
    {
        $this->iconLight = $iconLight;
    }

    public function getIconDark(): ?string
    {
        return $this->iconDark;
    }

    public function setIconDark(?string $iconDark): void
    {
        $this->iconDark = $iconDark;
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
