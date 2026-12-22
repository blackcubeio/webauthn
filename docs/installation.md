# Installation

## Composer

```bash
composer require blackcube/webauthn
```

PHP 8.2 or later. Depends on `web-auth/webauthn-lib` (the verification), `yiisoft/active-record`, `yiisoft/db` and
`yiisoft/event-dispatcher` (the models and their dates), `yiisoft/cache`, `psr/simple-cache` and `yiisoft/session` (the
challenges), `yiisoft/yii-console` (the command), `psr/log`, `psr/http-message`, `psr/http-server-handler` and
`psr/http-server-middleware`.

## The configuration plugin

The package ships a configuration for `yiisoft/config` (`config/configuration.php`):

| File | Gives |
|---|---|
| `config/common/params.php` | the `blackcube/webauthn` params, all `null` |
| `config/common/di.php` | `WebauthnConfig` in the container, built from the params; `null` means the default |
| `config/console/params.php` | the command `webauthn:refreshDevices` for `yiisoft/yii-console` |

`Webauthn` and `PasskeyChallenges` need no definition: the container builds them with the `LoggerInterface`, the
`Psr\SimpleCache\CacheInterface` and the `SessionInterface` of the application.

## Params

`config/params.php` of the application:

```php
'blackcube/webauthn' => [
    'rpId' => 'example.com',             // the domain the passkeys belong to
    'origin' => 'https://example.com',   // the origin the browser signs
    'timeout' => 60000,                  // milliseconds given to the user at the authenticator
    'challengeLength' => 32,             // random bytes of a challenge
    'challengeTtl' => 120,               // seconds a challenge stays valid
],
```

| Param | Default | Role |
|---|---|---|
| `rpId` | the host of the request, else `localhost` | the relying party identifier: a passkey only works on this domain and its subdomains |
| `origin` | scheme, host and port of the request, else `https://<rpId>` | compared with the origin the browser signed |
| `timeout` | `60000` | the time the authenticator leaves to the user, in milliseconds |
| `challengeLength` | `32` | the number of random bytes of a challenge |
| `challengeTtl` | `120` | how long an issued challenge waits for its ceremony, in seconds |

Behind a proxy, the request may not carry the public host: set `rpId` and `origin`.

## The cache or the session

A challenge is issued by one request and taken by the next one: it must outlive the request. `PasskeyChallenges`
keeps it in the `Psr\SimpleCache\CacheInterface` of the container when the application defines one, a `RedisCache`
(`yiisoft/cache-redis`) or a database cache:

```php
use Psr\SimpleCache\CacheInterface;
use Yiisoft\Cache\Redis\RedisCache;

return [
    CacheInterface::class => RedisCache::class,
];
```

Without a cache, the container gives the `ArrayCache` `yiisoft/cache` defines by default
(`vendor/yiisoft/cache/config/di.php`), which forgets everything at the end of the request: the challenges are then
kept in the session (`webauthn_challenges`), each with its lifetime, the expired ones dropped at each new challenge. The
`SessionMiddleware` of `yiisoft/session` must then wrap the routes of the ceremonies.

## The samples

The package plays no migration and declares no model of the application. `samples/` holds what to copy:

| File | Copy to | Change |
|---|---|---|
| `samples/Migrations/M000000000000CreatePasskeys.php` | the migrations of the application | the owner column (`userId bigint` here), its foreign key towards the users table |
| `samples/Migrations/M000000000001CreatePasskeyDevices.php` | the migrations of the application | nothing |
| `samples/Models/Passkey.php` | `src/Models/` | the owner column, see [passkeys.md](passkeys.md) |
| `samples/Services/PasskeyCeremonies.php` | `src/Services/` | the passkey class, see [ceremonies.md](ceremonies.md) |
| `samples/Middlewares/PasskeyMiddleware.php` | `src/Middlewares/` | how to refuse, see [middleware.md](middleware.md) |

The samples are in the namespace `App\`: change it to the one of the application.

## Tests

```bash
composer install
vendor/bin/codecept build
vendor/bin/codecept run
```

The tests need:

| What | Where |
|---|---|
| a MySQL test database | `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USER`, `DB_PASSWORD` in a `.env` at the root (not committed); the tables are prefixed `webauthn_` (`tests/Support/MysqlHelper.php`), the sample migrations are played again at each run |
| a Redis | `127.0.0.1:6379` |

| Reference | Cases |
|---|---|
| `tests/Support/ReferenceCeremonies.php` | an enrolment then a login for ES256, RS256 and EdDSA, captured by `tests/Support/capture.cjs` with the virtual authenticator of Chromium and verified by `@simplewebauthn/server`, with the refusals of the reference: another challenge, another origin, another rpId at enrolment; another challenge, another origin, an altered signature, a counter already seen at login |
| `src/ExternalData/combined_aaguid.json` | the registry the command imports: 321 models, 636 icons |

A reference ceremony is a measurement: it is never edited to make a test pass. A red test means the PHP no longer
agrees with the reference.
