# The login middleware

`Middlewares\AbstractPasskeyMiddleware` is a PSR-15 middleware. Set in front of the handler of the application that
signs a user in, it verifies the login; the handler only signs in the owner of the passkey it receives.

```php
Route::post('/auth/passkeys/token')
    ->middleware(PasskeyMiddleware::class)
    ->action(PasskeySignInHandler::class),
```

## What it does

The body is `{challenge, credential}`: the challenge of the login options, and what `navigator.credentials.get()`
returned, in its JSON form. A JSON body needs the request body parser of the application in front of it.

1. takes the challenge from the cache (`ChallengePurpose::Login`): it serves once;
2. finds the passkey with `getPasskey($credential['id'])`;
3. refuses a passkey that is unknown or inactive;
4. verifies the signature against the public key and the counter of the passkey;
5. saves the new counter;
6. hands the request to the handler, the passkey in the attribute `passkey`.

Anything wrong at any step is answered by `refuse()`, with no difference between the causes: telling them apart would
tell a stranger which keys exist. The cause is logged as a warning, when a `LoggerInterface` is given.

## What the application writes

Two methods:

```php
namespace App\Middlewares;

use App\Models\Passkey;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Blackcube\Webauthn\Middlewares\AbstractPasskeyMiddleware;
use Blackcube\Webauthn\PasskeyChallenges;
use Blackcube\Webauthn\Webauthn;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

class PasskeyMiddleware extends AbstractPasskeyMiddleware
{
    public function __construct(
        Webauthn $webauthn,
        PasskeyChallenges $passkeyChallenges,
        protected readonly ResponseFactoryInterface $responseFactory,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($webauthn, $passkeyChallenges, $logger);
    }

    protected function getPasskey(string $credentialId): ?PasskeyInterface
    {
        return Passkey::getById($credentialId);
    }

    protected function refuse(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->createResponse(401);
    }
}
```

The constructor is the application's: it injects what its `refuse()` needs (a response factory, a JSON response, a
translator…). `getPasskey()` is where an inactive owner is refused too: answer `null` for a passkey whose user is
blocked.

## The handler

```php
public function handle(ServerRequestInterface $request): ResponseInterface
{
    /** @var Passkey $passkey */
    $passkey = $request->getAttribute('passkey');
    $userId = $passkey->getOwnerId();
    // the session or the token of the application
}
```

## Changing a step

Every step is `protected`:

| Member | Default |
|---|---|
| `verify(ServerRequestInterface): ?PasskeyInterface` | steps 1 to 5; `null` refuses |
| `withPasskey(ServerRequestInterface, PasskeyInterface): ServerRequestInterface` | the attribute `passkey` |
| `PASSKEY_ATTRIBUTE` | `'passkey'` |
| `$webauthn`, `$passkeyChallenges`, `$logger` | what the constructor received |

A body of another shape (a form field, other names) is read by overriding `verify()`.
