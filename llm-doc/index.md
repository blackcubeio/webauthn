# blackcube/webauthn — LLM index

**Role:** passkeys that a Yii3 application adds to itself: the code of the passkey routes, enrolment, list, removal, login (`AbstractPasskeyCeremonies`), the options of the two WebAuthn ceremonies and their verification (`Webauthn`, on `web-auth/webauthn-lib`), single-use challenges in the PSR-16 cache of the application, in the session when it has none (`PasskeyChallenges`), the passkey contract and model without its owner (`PasskeyInterface`, `AbstractPasskey`), a PSR-15 login middleware to extend (`AbstractPasskeyMiddleware`), and the catalogue of authenticator models (`webauthn:refreshDevices`, `PasskeyDevice`). Not a server: no route, no handler, no migration played; the application gives its passkey class, calls the method of each route in its own handlers, owns the users, copies the samples, and signs the user in.

## Package card

| | |
|---|---|
| Package | `blackcube/webauthn` (`composer.json:2`) |
| Namespace | `Blackcube\Webauthn` (`composer.json:51-55`) |
| Classes | `AbstractPasskeyCeremonies` (`src/AbstractPasskeyCeremonies.php:33`), `Webauthn` (`src/Webauthn.php:57`), `WebauthnConfig` (`src/WebauthnConfig.php:24`), `PasskeyChallenges` (`src/PasskeyChallenges.php:31`), `PendingChallenge` (`src/PendingChallenge.php:21`), `Enums\ChallengePurpose` enum `Enrol`/`Login` (`src/Enums/ChallengePurpose.php:22-23`), `Interfaces\PasskeyInterface` (`src/Interfaces/PasskeyInterface.php`), `Models\AbstractPasskey` (`src/Models/AbstractPasskey.php:31`), `Models\PasskeyDevice` (`src/Models/PasskeyDevice.php:28`), `Middlewares\AbstractPasskeyMiddleware` (`src/Middlewares/AbstractPasskeyMiddleware.php:33`), `Commands\RefreshDevicesCommand` (`src/Commands/RefreshDevicesCommand.php:37`) |
| Samples (namespace `App\`, not autoloaded) | `samples/Migrations/M000000000000CreatePasskeys.php`, `samples/Migrations/M000000000001CreatePasskeyDevices.php`, `samples/Models/Passkey.php`, `samples/Services/PasskeyCeremonies.php`, `samples/Middlewares/PasskeyMiddleware.php` |
| Data | `src/ExternalData/combined_aaguid.json` (AAGUID registry, 321 models, 5 723 115 bytes) |
| Defaults | `timeout` 60000 ms, `challengeLength` 32 bytes, `challengeTtl` 120 s, `rpId` from the request host else `localhost`, `origin` from the request else `https://<rpId>` (`src/WebauthnConfig.php:26-66`, `config/common/di.php:16-25`) |
| Requires | PHP ^8.2, `psr/http-message` ^2.0, `psr/http-server-handler` ^1.0, `psr/http-server-middleware` ^1.0, `psr/log` ^3.0, `psr/simple-cache` ^2.0 \|\| ^3.0, `web-auth/webauthn-lib` ^5.3, `yiisoft/active-record` ^1.1, `yiisoft/cache` ^3.2, `yiisoft/db` ^2.1, `yiisoft/event-dispatcher` ^1.1, `yiisoft/session` ^3.0, `yiisoft/yii-console` ^2.4 (`composer.json:26-40`) |
| Yii config | config-plugin (`config/configuration.php:11-22`): `params` (block `blackcube/webauthn`, all `null`), `di` (`WebauthnConfig` from the params), `params-console` (`webauthn:refreshDevices` for `yiisoft/yii-console`); `Webauthn`, `PasskeyChallenges` and the `PasskeyCeremonies` of the application are autowired |
| License | BSD-3-Clause |

## Rules

- Bytes cross the wire and are stored in base64url without padding: challenge, credential id, public key, user handle. Options are answered as arrays in the JSON forms of the browser API (`Webauthn::toArray()`, `src/Webauthn.php:333-341`).
- Algorithms EdDSA (-8), ES256 (-7), RS256 (-257), in this order, offered and verified (`src/Webauthn.php:62-66`, `:305-316`). User verification required, resident key required, attestation `none`, `credProps` at enrolment, relying party name `''` (`src/Webauthn.php:249-300`).
- A verification uses the challenge the caller gives — the server's copy, from `PasskeyChallenges::take()` — never the one inside `clientDataJSON`.
- `take()` deletes the challenge at its first read, verified or not (`src/PasskeyChallenges.php:67-92`); the purpose is part of the key (`:141-144`): a challenge issued for `Enrol` is not found for `Login`. An enrolment challenge keeps its owner and its user handle: `enrol()` refuses another owner and stores that user handle.
- A challenge must outlive the request: kept in the PSR-16 cache when the application defines a persistent one; when the container gives the default `ArrayCache` (no cache), kept in the session with its `expiresAt`, the expired entries dropped at each new challenge. Tests use a `RedisCache`, and an `ArrayCache` with a native `Session` for the session path.
- A refused ceremony is `null`, never an exception: `enrol()`, `verify()` (`src/AbstractPasskeyCeremonies.php:93-156`, `:207-263`), `verifyRegistration()` (`src/Webauthn.php:132-169`), `verifyAuthentication()` (`:178-210`); the reason is logged as a warning (`src/Webauthn.php:160`, `:163`, `:201`, `:204`, and the ceremonies), a passkey that cannot be written as an error.
- The owner of a passkey is the application's: `getOwnerId()`, `setOwnerId()` (`int|string`) and static `queryByOwnerId()` are abstract in `AbstractPasskey`; the sample maps them on `userId bigint`.
- No foreign key from `passkeys.aaguid` to `passkeyDevices`: the AAGUID is resolved when shown.
- Nothing is `final`, every member is `protected` or `public`: the application extends instead of configuring.

## Parts

| File | Content | Read when |
|---|---|---|
| `ceremonies.md` | `AbstractPasskeyCeremonies` (the routes), `Webauthn`, `WebauthnConfig`, `PasskeyChallenges`: signatures, steps, logs, stored values, refusals. | before writing a passkey handler |
| `passkeys.md` | `PasskeyInterface`, `AbstractPasskey`, the sample table and model, owner mapping. | before creating the table or the model of the application |
| `middleware.md` | `AbstractPasskeyMiddleware`: `verify()` of the ceremonies in front of a handler, `refuse()`, attribute, the sample. | before plugging the login |
| `devices.md` | `webauthn:refreshDevices`, `PasskeyDevice`, the registry, the table. | before showing the model of a passkey |
| `integration.md` | Composer, config-plugin, params, cache or session, samples, routes, tests and their references. | before plugging the package in or running its tests |
| `extension.md` | What extends, what does not, how a change is made. | before changing or extending the package |
