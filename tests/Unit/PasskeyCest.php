<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use App\Migrations\M000000000000CreatePasskeys;
use App\Models\Passkey;
use Blackcube\Webauthn\Tests\Support\MysqlHelper;
use Blackcube\Webauthn\Tests\Support\ReferenceCeremonies;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\Webauthn;
use Blackcube\Webauthn\WebauthnConfig;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use Webauthn\CredentialRecord;
use Yiisoft\Db\Connection\ConnectionProvider;
use Yiisoft\Db\Migration\Informer\NullMigrationInformer;
use Yiisoft\Db\Migration\Migrator;

/**
 * Tests of the sample passkeys table and of the sample Passkey on the real test base: the keys enrolled by the
 * reference library are stored, read back, and log in with the reference ceremonies.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyCest
{
    private const OWNER_ID = 42;

    private static bool $migrated = false;

    public function _before(UnitTester $I): void
    {
        $mysqlHelper = new MysqlHelper();
        $db = $mysqlHelper->createConnection();
        ConnectionProvider::set($db);

        if (self::$migrated === false) {
            require_once dirname(__DIR__, 2) . '/samples/Migrations/M000000000000CreatePasskeys.php';
            require_once dirname(__DIR__, 2) . '/samples/Models/Passkey.php';
            $migrator = new Migrator($db, new NullMigrationInformer());
            $createPasskeys = new M000000000000CreatePasskeys();
            $appliedMigrations = $migrator->getHistory();
            if (isset($appliedMigrations[M000000000000CreatePasskeys::class]) === true) {
                $migrator->down($createPasskeys);
            }
            $migrator->up($createPasskeys);
            self::$migrated = true;
        }
    }

    public function testReferenceKeysAreStoredAndReadBack(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $credential = $ceremony['registration']['credential'];
            $this->storeReferenceKey($ceremony);

            $passkey = Passkey::getById($credential['id']);

            $I->assertInstanceOf(Passkey::class, $passkey, $ceremony['algorithm']);
            $I->assertSame(self::OWNER_ID, $passkey->getOwnerId(), $ceremony['algorithm']);
            $I->assertSame($credential['publicKey'], $passkey->getCredentialPublicKey(), $ceremony['algorithm']);
            $I->assertSame($ceremony['registration']['options']['user']['id'], $passkey->getUserHandle(), $ceremony['algorithm']);
            $I->assertSame($credential['counter'], $passkey->getCounter(), $ceremony['algorithm']);
            $I->assertSame($credential['aaguid'], $passkey->getAaguid(), $ceremony['algorithm']);
            $I->assertSame(implode(',', $credential['transports']), $passkey->getTransports(), $ceremony['algorithm']);
            $I->assertTrue($passkey->isActive(), $ceremony['algorithm']);
            $I->assertInstanceOf(DateTimeImmutable::class, $passkey->getDateCreate(), $ceremony['algorithm']);
        }
    }

    public function testStoredKeysLogInAndKeepTheirCounter(UnitTester $I): void
    {
        $webauthn = new Webauthn(new WebauthnConfig(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN), new NullLogger());

        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $authentication = $ceremony['authentication'];
            $this->storeReferenceKey($ceremony);
            $passkey = Passkey::getById($ceremony['registration']['credential']['id']);
            $credentialRecord = $webauthn->createCredentialRecord(
                $passkey->getId(),
                $passkey->getCredentialPublicKey(),
                $passkey->getUserHandle(),
                $passkey->getCounter(),
                explode(',', $passkey->getTransports()),
                $passkey->getAaguid()
            );

            $checkedCredentialRecord = $webauthn->verifyAuthentication(
                $authentication['response'],
                $authentication['options']['challenge'],
                $credentialRecord
            );
            $I->assertInstanceOf(CredentialRecord::class, $checkedCredentialRecord, $ceremony['algorithm']);
            $passkey->setCounter($checkedCredentialRecord->counter);
            $passkey->save();

            $I->assertSame($authentication['newCounter'], Passkey::getById($passkey->getId())->getCounter(), $ceremony['algorithm']);
        }
    }

    public function testPasskeysAreListedByOwner(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $this->storeReferenceKey($ceremony);
        }

        $I->assertSame(3, (int) Passkey::queryByOwnerId(self::OWNER_ID)->count());
        $I->assertSame(0, (int) Passkey::queryByOwnerId(self::OWNER_ID + 1)->count());
    }

    public function testUnknownPasskeyIsNull(UnitTester $I): void
    {
        $I->assertNull(Passkey::getById('unknown-credential'));
    }

    /**
     * The key as the reference library enrolled it, stored afresh: a previous run leaves its row, it is replaced.
     */
    private function storeReferenceKey(array $ceremony): void
    {
        $credential = $ceremony['registration']['credential'];
        $passkey = new Passkey();
        $passkey->setId($credential['id']);
        $passkey->setName($ceremony['algorithm']);
        $passkey->setOwnerId(self::OWNER_ID);
        $passkey->setType($credential['credentialType']);
        $passkey->setAttestationType($credential['fmt']);
        $passkey->setAaguid($credential['aaguid']);
        $passkey->setCredentialPublicKey($credential['publicKey']);
        $passkey->setUserHandle($ceremony['registration']['options']['user']['id']);
        $passkey->setCounter($credential['counter']);
        $passkey->setTransports(implode(',', $credential['transports']));
        $transaction = ConnectionProvider::get()->beginTransaction();
        try {
            $previousPasskey = Passkey::getById($credential['id']);
            if ($previousPasskey !== null) {
                $previousPasskey->delete();
            }
            $passkey->save();
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }
}
