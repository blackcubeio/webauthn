# The login middleware

`Middlewares\AbstractPasskeyMiddleware` is a PSR-15 middleware. Set in front of the handler of the application that
signs a user in, it verifies the login with the ceremonies of the application; the handler only signs in the owner of
the passkey it receives.

```php
Route::post('/auth/passkeys/token')
    ->middleware(PasskeyMiddleware::class)
    ->action(PasskeySignInHandler::class),
```

## What it does

The body is `{challenge, credential}`: the challenge of the login options, and what `navigator.credentials.get()`
returned, in its JSON form. A JSON body needs the request body parser of the application in front of it.

1. calls `verify($request->getParsedBody(), $request)` of the ceremonies (see [ceremonies.md](ceremonies.md)): the
   challenge taken once, the passkey found and active, the signature verified, the new counter saved;
2. hands the request to the handler, the passkey in the attribute `passkey`.

A refused login is answered by `refuse()`, with no difference between the causes: telling them apart would tell a
stranger which keys exist. The cause is logged by the ceremonies.

## What the application writes

One method, and the constructor:

```php
namespace App\Middlewares;

use App\Services\PasskeyCeremonies;
use Blackcube\Webauthn\Middlewares\AbstractPasskeyMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class PasskeyMiddleware extends AbstractPasskeyMiddleware
{
    public function __construct(
        PasskeyCeremonies $passkeyCeremonies,
        protected readonly ResponseFactoryInterface $responseFactory,
    ) {
        parent::__construct($passkeyCeremonies);
    }

    protected function refuse(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->createResponse(401);
    }
}
```

The constructor is the application's: it takes its `PasskeyCeremonies` and injects what its `refuse()` needs (a
response factory, a JSON response, a translator…).

## The handler

```php
public function handle(ServerRequestInterface $request): ResponseInterface
{
    /** @var Passkey $passkey */
    $passkey = $request->getAttribute('passkey');
    $userId = $passkey->getOwnerId();
    // the session or the token of the application; a blocked owner is refused here
}
```

## Changing a step

| Member | Default |
|---|---|
| `withPasskey(ServerRequestInterface, PasskeyInterface): ServerRequestInterface` | the attribute `passkey` |
| `PASSKEY_ATTRIBUTE` | `'passkey'` |
| `$passkeyCeremonies` | what the constructor received |

A body of another shape (a form field, other names) is read by overriding `verify()` in the ceremonies of the
application.
