<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Support;

use App\Migrations\M000000000000CreatePasskeys;
use App\Models\Passkey;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Migration\Informer\NullMigrationInformer;
use Yiisoft\Db\Migration\Migrator;

/**
 * The sample passkeys table on the test base, and the keys enrolled by the reference library stored in it.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class ReferencePasskeys
{
    public const OWNER_ID = 42;

    /**
     * Plays the sample migration again, from an empty table.
     */
    public static function migrate(ConnectionInterface $db): void
    {
        require_once dirname(__DIR__, 2) . '/samples/Migrations/M000000000000CreatePasskeys.php';
        require_once dirname(__DIR__, 2) . '/samples/Models/Passkey.php';
        $migrator = new Migrator($db, new NullMigrationInformer());
        $createPasskeys = new M000000000000CreatePasskeys();
        $appliedMigrations = $migrator->getHistory();
        if (isset($appliedMigrations[M000000000000CreatePasskeys::class]) === true) {
            $migrator->down($createPasskeys);
        }
        $migrator->up($createPasskeys);
    }

    /**
     * Stores the key of a reference ceremony as it was enrolled, in place of the one left by a previous test.
     */
    public static function store(ConnectionInterface $db, array $ceremony): Passkey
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
        $transaction = $db->beginTransaction();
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

        return $passkey;
    }
}
