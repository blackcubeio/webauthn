# blackcube/webauthn

Passkeys for Yii3: the options of the two WebAuthn ceremonies, their verification, single-use challenges kept in the
cache of the application, a passkey model the application extends, a login middleware it extends, and a command that
fills the catalogue of authenticator models. The application keeps its routes, its users and its session.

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
(`samples/Models/Passkey.php`) and the login middleware (`samples/Middlewares/PasskeyMiddleware.php`). Then:

```php
// the browser asks for a login: options in JSON, the challenge kept in the cache
$challenge = $passkeyChallenges->issue(ChallengePurpose::Login);
$requestOptions = $webauthn->getRequestOptions($challenge, $request);
```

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
| Ceremonies | `Webauthn`, `WebauthnConfig`, `PasskeyChallenges`: enrolment and login, step by step | [docs/ceremonies.md](docs/ceremonies.md) |
| Passkeys | `PasskeyInterface`, `AbstractPasskey`, the sample table and model | [docs/passkeys.md](docs/passkeys.md) |
| Login middleware | `AbstractPasskeyMiddleware`: what it verifies, what the application writes | [docs/middleware.md](docs/middleware.md) |
| Devices | `webauthn:refreshDevices <path>`, `PasskeyDevice`, the AAGUID registry | [docs/devices.md](docs/devices.md) |

## Related packages

| Package | |
|---|---|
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
