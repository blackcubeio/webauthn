<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Support;

use Yiisoft\Db\Cache\SchemaCache;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Mysql\Connection;
use Yiisoft\Db\Mysql\Driver;
use Yiisoft\Test\Support\SimpleCache\MemorySimpleCache;

/**
 * Creates the MySQL connection used by the test suites, from the DB_* variables of the .env file. The tables are
 * prefixed with webauthn_: the test base is shared with other packages, which have their own passkeys table.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class MysqlHelper
{
    public const TABLE_PREFIX = 'webauthn_';

    private static ?ConnectionInterface $connection = null;

    public function createConnection(): ConnectionInterface
    {
        if (self::$connection === null) {
            $driver = $_ENV['DB_DRIVER'] ?? 'mysql';
            $database = $_ENV['DB_DATABASE'] ?? '';
            $host = $_ENV['DB_HOST'] ?? 'localhost';
            $port = $_ENV['DB_PORT'] ?? '3306';
            $user = $_ENV['DB_USER'] ?? '';
            $password = $_ENV['DB_PASSWORD'] ?? '';

            $pdoDriver = new Driver($driver . ':host=' . $host . ';dbname=' . $database . ';port=' . $port, $user, $password);
            $pdoDriver->charset('UTF8MB4');

            self::$connection = new Connection($pdoDriver, new SchemaCache(new MemorySimpleCache()));
            self::$connection->setTablePrefix(self::TABLE_PREFIX);
        }

        return self::$connection;
    }
}
