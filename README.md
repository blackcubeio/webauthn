# blackcube/webauthn

Passkeys for Yii3: the code of the passkey routes (enrolment, list, removal, login), single-use challenges kept in the
cache of the application (in the session when it has none), a passkey model the application extends, a login
middleware it extends, and a command that fills the catalogue of authenticator models. The application gives its
passkey model, calls the method of each route in its own handlers, and keeps its users and its session.

Documentation: [docs/](docs/index.md) for developers, [llm-doc/](llm-doc/index.md) for LLMs — both shipped in the
package.

## Installation

```bash
composer require blackcube/webauthn
```

The configuration plugin registers `WebauthnConfig` in the container from the `blackcube/webauthn` params, and the
command `webauthn:refreshDevices` in `yiisoft/yii-console`.

## Usage

Copy the samples into the application: the migrations (`samples/Migrations`), the passkey model
(`samples/Models/Passkey.php`), the ceremonies (`samples/Services/PasskeyCeremonies.php`) and the login middleware
(`samples/Middlewares/PasskeyMiddleware.php`). Then each handler calls the method of its route:

```php
$creationOptions = $passkeyCeremonies->enrolOptions($userId, $userHandle, $userName, $userDisplayName, $request);
$passkey = $passkeyCeremonies->enrol($userId, $request->getParsedBody(), $request);     // null when refused
$passkeysQuery = $passkeyCeremonies->queryPasskeys($userId);
$removed = $passkeyCeremonies->remove($userId, $passkeyId);
$requestOptions = $passkeyCeremonies->loginOptions($request);
$passkey = $passkeyCeremonies->verify($request->getParsedBody(), $request);              // null when refused
```

The login can also be verified by the middleware, in front of the handler that signs in:

```php
// the browser posts {challenge, credential}: the middleware verifies it, the handler of the application signs in
Route::post('/auth/passkeys/token')
    ->middleware(PasskeyMiddleware::class)
    ->action(PasskeySignInHandler::class),
```

```php
// in PasskeySignInHandler
$passkey = $request->getAttribute('passkey');   // the verified passkey, its counter saved
$userId = $passkey->getOwnerId();
```

| Topic | | |
|---|---|---|
| Ceremonies | `AbstractPasskeyCeremonies`, the routes; `Webauthn`, `WebauthnConfig`, `PasskeyChallenges` beneath | [docs/ceremonies.md](docs/ceremonies.md) |
| Passkeys | `PasskeyInterface`, `AbstractPasskey`, the sample table and model | [docs/passkeys.md](docs/passkeys.md) |
| Login middleware | `AbstractPasskeyMiddleware`: the login in front of a handler, what the application writes | [docs/middleware.md](docs/middleware.md) |
| Devices | `webauthn:refreshDevices <path>`, `PasskeyDevice`, the AAGUID registry | [docs/devices.md](docs/devices.md) |

## Related packages

| Package | |
|---|---|
| [`@blackcube/nestjs-webauthn`](https://www.npmjs.com/package/@blackcube/nestjs-webauthn) ([GitHub](https://github.com/blackcubeio/nestjs-webauthn)) | the same ceremonies for a NestJS application |
| [`axum-webauthn`](https://crates.io/crates/axum-webauthn) ([GitHub](https://github.com/blackcubeio/axum-webauthn)) | the same ceremonies for an axum application |
| [`@blackcube/aurelia-webauthn`](https://www.npmjs.com/package/@blackcube/aurelia-webauthn) ([GitHub](https://github.com/blackcubeio/aurelia-webauthn)) | the browser side for Aurelia 2: a service and two attributes that run the ceremonies |

## Tests

```bash
composer install
vendor/bin/codecept build
vendor/bin/codecept run
```

A MySQL test database (tables prefixed `webauthn_`), a local Redis, and reference ceremonies captured with Chromium and
verified by `@simplewebauthn/server`; no mock. See [docs/installation.md](docs/installation.md).

## License

BSD-3-Clause, see [LICENSE.md](LICENSE.md).
