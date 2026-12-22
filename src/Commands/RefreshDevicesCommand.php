<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Commands;

use Blackcube\Webauthn\Models\PasskeyDevice;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Yiisoft\Yii\Console\ExitCode;

/**
 * Refreshes the catalogue of authenticator models from the AAGUID registry shipped in the package
 * (src/ExternalData/combined_aaguid.json): the icons are written as <aaguid>_<light|dark>.<svg|png> in the directory
 * given as argument, the passkeyDevices table gets the name and the icon files of each model, and the models gone
 * from the registry are removed, with their icons. The other files of the directory are left as they are.
 *
 *     ./yii webauthn:refreshDevices /path/to/icons
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
#[AsCommand(
    name: 'webauthn:refreshDevices',
    description: 'Refreshes the passkey devices and their icons from the AAGUID registry',
)]
class RefreshDevicesCommand extends Command
{
    protected const REGISTRY_FILE = __DIR__ . '/../ExternalData/combined_aaguid.json';
    protected const ICON_FILE_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}_(light|dark)\.(svg|png)$/';
    protected const SVG_DATA_PREFIX = 'data:image/svg+xml;base64,';
    protected const PNG_DATA_PREFIX = 'data:image/png;base64,';

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::REQUIRED, 'The directory where the icons are written');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $status = ExitCode::UNSPECIFIED_ERROR;
        $iconDirectory = rtrim((string) $input->getArgument('path'), '/');
        if (file_exists($iconDirectory) === false) {
            mkdir($iconDirectory, 0755, true);
        }

        if (is_dir($iconDirectory) === false || is_writable($iconDirectory) === false) {
            $output->writeln('<error>The directory ' . $iconDirectory . ' cannot be written</error>');
        } else {
            $removedIcons = $this->cleanIcons($iconDirectory);
            $registry = $this->readRegistry();
            $devices = [];
            $writtenIcons = 0;
            foreach ($registry as $aaguid => $registryEntry) {
                $iconLight = $this->writeIcon($iconDirectory, (string) $aaguid, 'light', $registryEntry['icon_light'] ?? null);
                $iconDark = $this->writeIcon($iconDirectory, (string) $aaguid, 'dark', $registryEntry['icon_dark'] ?? null);
                $writtenIcons += ($iconLight === null ? 0 : 1) + ($iconDark === null ? 0 : 1);
                $devices[(string) $aaguid] = [
                    'name' => (string) ($registryEntry['name'] ?? ''),
                    'iconLight' => $iconLight,
                    'iconDark' => $iconDark,
                ];
            }
            $removedDevices = $this->saveDevices($devices);
            $output->writeln('Icons removed: ' . $removedIcons . ', icons written: ' . $writtenIcons);
            $output->writeln('Devices saved: ' . count($devices) . ', devices removed: ' . $removedDevices);
            $status = ExitCode::OK;
        }

        return $status;
    }

    /**
     * The class of the models, the application can give its own.
     *
     * @return class-string<PasskeyDevice>
     */
    protected function getPasskeyDeviceClass(): string
    {
        return PasskeyDevice::class;
    }

    /**
     * The registry, AAGUID => {name, icon_light, icon_dark}, the icons as data URIs.
     */
    protected function readRegistry(): array
    {
        $registryJson = file_get_contents(static::REGISTRY_FILE);

        return json_decode($registryJson, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Removes the icons written by a previous run, and only them.
     */
    protected function cleanIcons(string $iconDirectory): int
    {
        $removedIcons = 0;
        foreach (scandir($iconDirectory) as $fileName) {
            if (preg_match(static::ICON_FILE_PATTERN, $fileName) === 1) {
                unlink($iconDirectory . '/' . $fileName);
                $removedIcons++;
            }
        }

        return $removedIcons;
    }

    /**
     * Writes one icon of the registry, and returns its file name, or null when the registry has no SVG nor PNG for it.
     */
    protected function writeIcon(string $iconDirectory, string $aaguid, string $variant, ?string $dataUri): ?string
    {
        $iconFileName = null;
        $extension = null;
        $base64Icon = null;
        if ($dataUri !== null && str_starts_with($dataUri, static::SVG_DATA_PREFIX) === true) {
            $extension = 'svg';
            $base64Icon = substr($dataUri, strlen(static::SVG_DATA_PREFIX));
        } elseif ($dataUri !== null && str_starts_with($dataUri, static::PNG_DATA_PREFIX) === true) {
            $extension = 'png';
            $base64Icon = substr($dataUri, strlen(static::PNG_DATA_PREFIX));
        }

        if ($base64Icon !== null) {
            $iconBytes = base64_decode($base64Icon, true);
            if ($iconBytes !== false) {
                $iconFileName = $aaguid . '_' . $variant . '.' . $extension;
                file_put_contents($iconDirectory . '/' . $iconFileName, $iconBytes);
            }
        }

        return $iconFileName;
    }

    /**
     * Saves the models of the registry and removes the ones gone from it, in one transaction.
     *
     * @param array<string, array{name: string, iconLight: ?string, iconDark: ?string}> $devices
     */
    protected function saveDevices(array $devices): int
    {
        $passkeyDeviceClass = $this->getPasskeyDeviceClass();
        $removedDevices = 0;
        $transaction = (new $passkeyDeviceClass())->db()->beginTransaction();
        try {
            $existingDevices = [];
            $existingDevicesQuery = $passkeyDeviceClass::query();
            /** @var PasskeyDevice $existingDevice */
            foreach ($existingDevicesQuery->each() as $existingDevice) {
                if (isset($devices[$existingDevice->getAaguid()]) === true) {
                    $existingDevices[$existingDevice->getAaguid()] = $existingDevice;
                } else {
                    $existingDevice->delete();
                    $removedDevices++;
                }
            }

            foreach ($devices as $aaguid => $device) {
                $passkeyDevice = $existingDevices[$aaguid] ?? null;
                if ($passkeyDevice === null) {
                    $passkeyDevice = new $passkeyDeviceClass();
                    $passkeyDevice->setAaguid($aaguid);
                }
                $passkeyDevice->setName($device['name']);
                $passkeyDevice->setIconLight($device['iconLight']);
                $passkeyDevice->setIconDark($device['iconDark']);
                $passkeyDevice->save();
            }
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }

        return $removedDevices;
    }
}
