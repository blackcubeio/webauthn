<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace App\Migrations;

use Yiisoft\Db\Migration\MigrationBuilder;
use Yiisoft\Db\Migration\RevertibleMigrationInterface;
use Yiisoft\Db\Schema\Column\ColumnBuilder;

/**
 * Sample migration to create the passkeys table: copy it into the migrations of the application and give the owner
 * column the type of the users table (bigint here). The package does not play it.
 *
 * The owner column has no foreign key here: add the one towards the users table of the application.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class M000000000000CreatePasskeys implements RevertibleMigrationInterface
{
    public function up(MigrationBuilder $b): void
    {
        $b->createTable('{{%passkeys}}', [
            'id' => ColumnBuilder::string()->notNull(),
            'name' => ColumnBuilder::string()->notNull(),
            'userId' => ColumnBuilder::bigint()->notNull(),
            'type' => ColumnBuilder::string()->notNull(),
            'attestationType' => ColumnBuilder::string()->notNull(),
            'aaguid' => ColumnBuilder::string(36),
            'credentialPublicKey' => ColumnBuilder::text()->notNull(),
            'userHandle' => ColumnBuilder::string()->notNull(),
            'counter' => ColumnBuilder::integer()->notNull()->defaultValue(0),
            'transports' => ColumnBuilder::string()->notNull()->defaultValue(''),
            'active' => ColumnBuilder::boolean()->notNull()->defaultValue(true),
            'dateCreate' => ColumnBuilder::datetime()->notNull(),
            'dateUpdate' => ColumnBuilder::datetime(),
            'PRIMARY KEY([[id]])',
        ]);

        $b->createIndex('{{%passkeys}}', 'passkeys__userId_idx', [
            'userId',
        ]);
        $b->createIndex('{{%passkeys}}', 'passkeys__userHandle_idx', [
            'userHandle',
        ]);
        $b->createIndex('{{%passkeys}}', 'passkeys__aaguid_idx', [
            'aaguid',
        ]);
    }

    public function down(MigrationBuilder $b): void
    {
        $b->dropTable('{{%passkeys}}');
    }
}
