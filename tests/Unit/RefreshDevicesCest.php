<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use App\Migrations\M000000000001CreatePasskeyDevices;
use Blackcube\Webauthn\Commands\RefreshDevicesCommand;
use Blackcube\Webauthn\Models\PasskeyDevice;
use Blackcube\Webauthn\Tests\Support\MysqlHelper;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yiisoft\Db\Connection\ConnectionProvider;
use Yiisoft\Db\Migration\Informer\NullMigrationInformer;
use Yiisoft\Db\Migration\Migrator;

/**
 * Tests of the command webauthn:refreshDevices on the real test base, with the registry shipped in the package: the
 * icons are written in a directory of tests/_output, the models in the sample passkeyDevices table.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class RefreshDevicesCest
{
    private const REGISTRY_DEVICES = 321;
    private const REGISTRY_ICONS = 636;
    private const ICON_FILE_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}_(light|dark)\.(svg|png)$/';

    private static bool $migrated = false;

    public function _before(UnitTester $I): void
    {
        $mysqlHelper = new MysqlHelper();
        $db = $mysqlHelper->createConnection();
        ConnectionProvider::set($db);

        if (self::$migrated === false) {
            require_once dirname(__DIR__, 2) . '/samples/Migrations/M000000000001CreatePasskeyDevices.php';
            $migrator = new Migrator($db, new NullMigrationInformer());
            $createPasskeyDevices = new M000000000001CreatePasskeyDevices();
            $appliedMigrations = $migrator->getHistory();
            if (isset($appliedMigrations[M000000000001CreatePasskeyDevices::class]) === true) {
                $migrator->down($createPasskeyDevices);
            }
            $migrator->up($createPasskeyDevices);
            self::$migrated = true;
        }
    }

    public function testRegistryIsImported(UnitTester $I): void
    {
        $iconDirectory = $this->getIconDirectory();
        $registry = json_decode(file_get_contents(dirname(__DIR__, 2) . '/src/ExternalData/combined_aaguid.json'), true);
        $commandTester = new CommandTester(new RefreshDevicesCommand());

        $status = $commandTester->execute([
            'path' => $iconDirectory,
        ]);

        $I->assertSame(Command::SUCCESS, $status);
        $I->assertSame(self::REGISTRY_DEVICES, (int) PasskeyDevice::query()->count());
        $I->assertCount(self::REGISTRY_ICONS, $this->listIcons($iconDirectory));
        foreach ($registry as $aaguid => $registryEntry) {
            $passkeyDevice = PasskeyDevice::getByAaguid($aaguid);
            $I->assertInstanceOf(PasskeyDevice::class, $passkeyDevice, $aaguid);
            $I->assertSame($registryEntry['name'], $passkeyDevice->getName(), $aaguid);
            $this->assertIcon($I, $iconDirectory, $registryEntry['icon_light'] ?? null, $passkeyDevice->getIconLight(), $aaguid . ' light');
            $this->assertIcon($I, $iconDirectory, $registryEntry['icon_dark'] ?? null, $passkeyDevice->getIconDark(), $aaguid . ' dark');
        }
    }

    public function testGoneDevicesAndIconsAreRemovedOtherFilesKept(UnitTester $I): void
    {
        $iconDirectory = $this->getIconDirectory();
        $goneAaguid = 'ffffffff-ffff-ffff-ffff-ffffffffffff';
        $goneDevice = new PasskeyDevice();
        $goneDevice->setAaguid($goneAaguid);
        $goneDevice->setName('Gone from the registry');
        $goneDevice->setIconLight($goneAaguid . '_light.png');
        $goneDevice->save();
        file_put_contents($iconDirectory . '/' . $goneAaguid . '_light.png', 'gone');
        file_put_contents($iconDirectory . '/notes.txt', 'kept');
        $commandTester = new CommandTester(new RefreshDevicesCommand());

        $status = $commandTester->execute([
            'path' => $iconDirectory,
        ]);

        $I->assertSame(Command::SUCCESS, $status);
        $I->assertNull(PasskeyDevice::getByAaguid($goneAaguid));
        $I->assertFileDoesNotExist($iconDirectory . '/' . $goneAaguid . '_light.png');
        $I->assertFileExists($iconDirectory . '/notes.txt');
        $I->assertSame(self::REGISTRY_DEVICES, (int) PasskeyDevice::query()->count());
        $I->assertCount(self::REGISTRY_ICONS, $this->listIcons($iconDirectory));
        $I->assertStringContainsString('devices removed: 1', $commandTester->getDisplay());
    }

    public function testPathThatIsAFileFails(UnitTester $I): void
    {
        $filePath = $this->getIconDirectory() . '/notes.txt';
        file_put_contents($filePath, 'not a directory');
        $commandTester = new CommandTester(new RefreshDevicesCommand());

        $status = $commandTester->execute([
            'path' => $filePath,
        ]);

        $I->assertSame(Command::FAILURE, $status);
        $I->assertStringContainsString('cannot be written', $commandTester->getDisplay());
    }

    private function getIconDirectory(): string
    {
        $iconDirectory = dirname(__DIR__) . '/_output/passkeyDevices';
        if (is_dir($iconDirectory) === false) {
            mkdir($iconDirectory, 0755, true);
        }

        return $iconDirectory;
    }

    private function listIcons(string $iconDirectory): array
    {
        $iconFiles = [];
        foreach (scandir($iconDirectory) as $fileName) {
            if (preg_match(self::ICON_FILE_PATTERN, $fileName) === 1) {
                $iconFiles[] = $fileName;
            }
        }

        return $iconFiles;
    }

    /**
     * The icon of the registry is the file the model names, byte for byte; no icon in the registry, no file named.
     */
    private function assertIcon(UnitTester $I, string $iconDirectory, ?string $dataUri, ?string $iconFileName, string $label): void
    {
        if ($dataUri === null || $dataUri === '') {
            $I->assertNull($iconFileName, $label);
        } else {
            $commaPosition = strpos($dataUri, ',');
            $iconBytes = base64_decode(substr($dataUri, $commaPosition + 1), true);
            $I->assertNotNull($iconFileName, $label);
            $I->assertSame($iconBytes, file_get_contents($iconDirectory . '/' . $iconFileName), $label);
        }
    }
}
