# webauthn — Login middleware

`abstract class AbstractPasskeyMiddleware implements MiddlewareInterface` (`src/Middlewares/AbstractPasskeyMiddleware.php:37`).

## Constructor

`(Webauthn $webauthn, PasskeyChallenges $passkeyChallenges, ?LoggerInterface $logger = null)`, the first two `protected readonly`, `$logger` `protected readonly`, `NullLogger` when `null` (`:41-49`).

## process() (`:51-61`)

`verify($request)`; `null` → `refuse($request)`; else `$handler->handle($this->withPasskey($request, $passkey))`. One exit.

## verify() (`:66-120`)

| Step | Line | Refusal log (warning) |
|---|---|---|
| `getParsedBody()`; needs `challenge` string, `credential` array with string `id` | `:69-79` | `Passkey login refused: the body carries no challenge and credential` |
| `take($challenge, ChallengePurpose::Login)` | `:80` | `Passkey login refused: no pending challenge` |
| `getPasskey($credential['id'])` (only when a challenge was pending) | `:85` | |
| `null` or `isActive() === false` | `:88-89` | `Passkey login refused: unknown or inactive passkey <id>` |
| `createCredentialRecord()` from the columns (transports split on `,`, `''` → `[]`), `verifyAuthentication($credential, $challenge, $record, $request)` | `:91-109` | logged by `Webauthn` (`WebAuthn login refused: …`) |
| `setCounter($record->counter)`, `save()` | `:111-113` | |

Answers the passkey, or `null`. The challenge is consumed before the passkey is read: a refused login cannot be retried with the same challenge.

## Abstract

| Method | Contract |
|---|---|
| `getPasskey(string $credentialId): ?PasskeyInterface` | `:133`; the application's model; `null` refuses (also the place to refuse a blocked owner) |
| `refuse(ServerRequestInterface $request): ResponseInterface` | `:138`; one answer for every cause |

## Attribute

`withPasskey()` (`:125-128`): `$request->withAttribute(static::PASSKEY_ATTRIBUTE, $passkey)`, `PASSKEY_ATTRIBUTE = 'passkey'` (`:39`). The handler reads `$request->getAttribute('passkey')` and signs in `getOwnerId()`.

## Sample (samples/Middlewares/PasskeyMiddleware.php)

Constructor adds `protected readonly ResponseFactoryInterface $responseFactory` and forwards the rest to the parent; `getPasskey()` → `Passkey::getById()`; `refuse()` → `createResponse(401)`.

## Route

```php
Route::post('/auth/passkeys/token')
    ->middleware(PasskeyMiddleware::class)
    ->action(PasskeySignInHandler::class),
```

A JSON body needs the request body parser of the application earlier in the stack.

## Tests (tests/Unit/PasskeyMiddlewareCest.php, 6 tests)

The 3 reference logins reach the handler with the passkey of owner 42, counter saved at 2; refused with 401 and the handler not called: a replayed challenge, a challenge never issued, an inactive passkey, an altered signature (counter stays 1), an empty body.
