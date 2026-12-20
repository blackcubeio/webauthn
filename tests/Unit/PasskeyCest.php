<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use App\Models\Passkey;
use Blackcube\Webauthn\Tests\Support\MysqlHelper;
use Blackcube\Webauthn\Tests\Support\ReferenceCeremonies;
use Blackcube\Webauthn\Tests\Support\ReferencePasskeys;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\Webauthn;
use Blackcube\Webauthn\WebauthnConfig;
use DateTimeImmutable;
use Psr\Log\NullLogger;
use Webauthn\CredentialRecord;
use Yiisoft\Db\Connection\ConnectionProvider;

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
    private static bool $migrated = false;

    public function _before(UnitTester $I): void
    {
        $mysqlHelper = new MysqlHelper();
        $db = $mysqlHelper->createConnection();
        ConnectionProvider::set($db);

        if (self::$migrated === false) {
            ReferencePasskeys::migrate($db);
            self::$migrated = true;
        }
    }

    public function testReferenceKeysAreStoredAndReadBack(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $credential = $ceremony['registration']['credential'];
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);

            $passkey = Passkey::getById($credential['id']);

            $I->assertInstanceOf(Passkey::class, $passkey, $ceremony['algorithm']);
            $I->assertSame(ReferencePasskeys::OWNER_ID, $passkey->getOwnerId(), $ceremony['algorithm']);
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
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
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
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        }

        $I->assertSame(3, (int) Passkey::queryByOwnerId(ReferencePasskeys::OWNER_ID)->count());
        $I->assertSame(0, (int) Passkey::queryByOwnerId(ReferencePasskeys::OWNER_ID + 1)->count());
    }

    public function testUnknownPasskeyIsNull(UnitTester $I): void
    {
        $I->assertNull(Passkey::getById('unknown-credential'));
    }
}
