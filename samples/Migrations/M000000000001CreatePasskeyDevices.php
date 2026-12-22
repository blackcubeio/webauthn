<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace App\Migrations;

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;
use Yiisoft\Db\Schema\Column\ColumnBuilder;

/**
 * Sample migration to create the passkeyDevices table, filled by the command webauthn:refreshDevices: copy it into
 * the migrations of the application. The package does not play it.
 *
 * passkeys.aaguid has no foreign key towards this table: a passkey keeps the model its authenticator announced, known
 * to the registry or not yet, and the application resolves it when it displays the passkey.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class M000000000001CreatePasskeyDevices implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $b->createTable('{{%passkeyDevices}}', [
            'aaguid' => ColumnBuilder::string(36)->notNull(),
            'name' => ColumnBuilder::string()->notNull(),
            'iconLight' => ColumnBuilder::string(),
            'iconDark' => ColumnBuilder::string(),
            'dateCreate' => ColumnBuilder::datetime()->notNull(),
            'dateUpdate' => ColumnBuilder::datetime(),
            'PRIMARY KEY([[aaguid]])',
        ]);
    }

    public function down(MigrationBuilder $b): void
    {
        $b->dropTable('{{%passkeyDevices}}');
    }
}
