# webauthn — Integration

## Split

- Package: the abstract ceremonies (the code of the routes), `Webauthn`, `WebauthnConfig`, `PasskeyChallenges`, the passkey contract and abstract model, the abstract login middleware, `PasskeyDevice`, the command, the registry, the samples. No route, no handler, no migration played, no user model.
- Application: the params, a persistent PSR-16 handler (else the session keeps the challenges), the migrations and models copied from `samples/` (owner column, foreign key to its users), its `PasskeyCeremonies` and `PasskeyMiddleware`, its handlers (each calls the method of its route and answers), the request body parser, the session or token, running `webauthn:refreshDevices`.

## Installation

```bash
composer require blackcube/webauthn
```

The archive excludes `tests`, `codeception.yml`, `composer.lock`, `docs/blackcube` and the dot files (`.gitattributes`); `src/` (with `ExternalData/`), `config/`, `samples/`, `docs/`, `llm-doc/` and `CHANGELOG.md` are shipped.

## Configuration plugin

| File | Content |
|---|---|
| `config/configuration.php:11-22` | `params` → `common/params.php`, `di` → `common/di.php`, `params-console` → `console/params.php` |
| `config/common/params.php` | `'blackcube/webauthn' => ['rpId' => null, 'origin' => null, 'timeout' => null, 'challengeLength' => null, 'challengeTtl' => null]` |
| `config/common/di.php:16-25` | `WebauthnConfig` built with the params, `null` → `null`, `null`, 60000, 32, 120 |
| `config/console/params.php:13-19` | `'yiisoft/yii-console' => ['commands' => ['webauthn:refreshDevices' => RefreshDevicesCommand::class]]` |

`config/params.php` of the application:

```php
'blackcube/webauthn' => [
    'rpId' => 'example.com',
    'origin' => 'https://example.com',
],
```

The container must provide `Psr\SimpleCache\CacheInterface` (`yiisoft/cache` defines it as `ArrayCache` in `vendor/yiisoft/cache/config/di.php:7`: the application redefines it as `RedisCache` or a database cache, or keeps it and the challenges go to the session), `Yiisoft\Session\SessionInterface` (`yiisoft/session`; its `SessionMiddleware` wraps the ceremony routes when there is no cache) and `Psr\Log\LoggerInterface`; the models need the `ConnectionProvider` of `yiisoft/db`.

## Routes (application, paths free)

| Route | Handler of the application calls | Answer of the handler (its choice) |
|---|---|---|
| `POST /account/passkeys/challenge` (signed in) | `enrolOptions($userId, $userHandle, $userName, $userDisplayName, $request)` | the options as JSON |
| `POST /account/passkeys` (signed in), body `{challenge, name, credential}` | `enrol($userId, $request->getParsedBody(), $request)` | `null` → 422, else the passkey |
| `GET /account/passkeys` (signed in) | `queryPasskeys($userId)` | the list |
| `DELETE /account/passkeys/{id}` (signed in) | `remove($userId, $id)` | `false` → 404, else 204 |
| `POST /auth/passkeys/challenge` | `loginOptions($request)` | the options as JSON |
| `POST /auth/passkeys/token`, body `{challenge, credential}` | `verify($request->getParsedBody(), $request)`, or `PasskeyMiddleware` then the attribute `passkey` | `null` → 401, else the session or token |

The owner is the one of the session or the token of the application, never a value of the body.

The browser side decodes the base64url fields into the native options and posts back the credential in base64url, `{challenge, credential}` / `{challenge, name, credential}`: `@blackcube/aurelia-webauthn` (npm) for Aurelia 2, checked against this package in Chromium.

## Tests

- Codeception, suite `Unit` (`tests/Unit.suite.yml`, module `Asserts`), bootstrap loads `.env` (`tests/_bootstrap.php`). On 2026-12-22: `WebauthnCest` 7, `PasskeyChallengesCest` 10, `PasskeyCest` 4, `PasskeyCeremoniesCest` 7, `PasskeyMiddlewareCest` 6, `RefreshDevicesCest` 3 — 37 tests, 2173 assertions. No mock.
- MySQL: `DB_DRIVER`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USER`, `DB_PASSWORD` in `.env` (gitignored); table prefix `webauthn_` (`tests/Support/MysqlHelper.php`); the sample migrations are reverted then played at each run (`tests/Support/ReferencePasskeys.php::migrate()`, `RefreshDevicesCest::_before()`).
- Redis: `127.0.0.1:6379`, a new `RedisCache` per step, so a challenge is only found if the cache outlives the instance. Without cache: a new `ArrayCache` per step and one native `Session` for the run, so a challenge is only found in the session (`PasskeyChallengesCest`).
- Reference: `tests/Support/ReferenceCeremonies.php` (constants `ES256`, `RS256`, `EDDSA`, `ALL`, `RP_ID` `webauthn.test`, `ORIGIN` `https://webauthn.test`, `USER_ID`), captured by `tests/Support/capture.cjs` (Chromium virtual authenticator ctap2/internal/resident/UV, verified by `@simplewebauthn/server` 14.0.3): enrolment then login per algorithm, user id `42` (handle `NDI`), AAGUID `01020304-0506-0708-0102-030405060708`, counter 1 then 2, with the refusals of the reference.
- `tests/Support/ReferencePasskeyChallenges.php` extends `PasskeyChallenges` with `keep()`: puts the fixed reference challenges in Redis through `keepChallenge()`, with their owner and user handle for an enrolment.

```bash
composer install
vendor/bin/codecept build
vendor/bin/codecept run
```

A reference ceremony is a measurement: never edit one to make a test pass.
