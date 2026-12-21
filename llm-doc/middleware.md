# webauthn — Login middleware

`abstract class AbstractPasskeyMiddleware implements MiddlewareInterface` (`src/Middlewares/AbstractPasskeyMiddleware.php:33`).

## Constructor

`(AbstractPasskeyCeremonies $passkeyCeremonies)`, `protected readonly` (`:37-40`).

## process() (`:42-52`)

`$passkeyCeremonies->verify($request->getParsedBody(), $request)` (see `ceremonies.md`); `null` → `refuse($request)`; else `$handler->handle($this->withPasskey($request, $passkey))`. One exit. The causes of a refusal are logged by the ceremonies.

## Abstract

| Method | Contract |
|---|---|
| `refuse(ServerRequestInterface $request): ResponseInterface` | `:65`; one answer for every cause |

## Attribute

`withPasskey()` (`:57-60`): `$request->withAttribute(static::PASSKEY_ATTRIBUTE, $passkey)`, `PASSKEY_ATTRIBUTE = 'passkey'` (`:35`). The handler reads `$request->getAttribute('passkey')` and signs in `getOwnerId()`; a blocked owner is refused there.

## Sample (samples/Middlewares/PasskeyMiddleware.php)

Constructor `(PasskeyCeremonies $passkeyCeremonies, protected readonly ResponseFactoryInterface $responseFactory)`, forwards the ceremonies to the parent (`:29-34`); `refuse()` → `createResponse(401)` (`:36-39`).

## Route

```php
Route::post('/auth/passkeys/token')
    ->middleware(PasskeyMiddleware::class)
    ->action(PasskeySignInHandler::class),
```

A JSON body needs the request body parser of the application earlier in the stack. Without the middleware, the sign-in handler calls `verify()` itself.

## Tests (tests/Unit/PasskeyMiddlewareCest.php, 6 tests)

The 3 reference logins reach the handler with the passkey of owner 42, counter saved at 2; refused with 401 and the handler not called: a replayed challenge, a challenge never issued, an inactive passkey, an altered signature (counter stays 1), an empty body.
