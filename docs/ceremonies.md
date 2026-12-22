# The ceremonies

The passkey routes are written in the package, once: `AbstractPasskeyCeremonies` holds what each route does. The
application extends it with its passkey class, and each of its handlers calls the method of its route, then answers
what it wants (a status, a token, a session).

| Class | Role |
|---|---|
| `AbstractPasskeyCeremonies` | the routes: enrolment, list, removal, login |
| `Webauthn` | the options the browser gives the authenticator, and the verification of what it returns |
| `WebauthnConfig` | relying party identifier, origin, timeout, challenge length and lifetime (see [installation.md](installation.md)) |
| `PasskeyChallenges` | the challenges waiting for their ceremony, in the cache of the application, in the session when it has none |

Everything crosses the wire in the JSON forms of the browser API (`PublicKeyCredentialCreationOptionsJSON`,
`RegistrationResponseJSON`…), bytes in base64url. The browser side decodes them into the native options and sends back
what the authenticator returned in the same form: `@blackcube/aurelia-webauthn` does it for an Aurelia 2 application.

## What the application writes

```php
namespace App\Services;

use App\Models\Passkey;
use Blackcube\Webauthn\AbstractPasskeyCeremonies;

class PasskeyCeremonies extends AbstractPasskeyCeremonies
{
    protected function getPasskeyClass(): string
    {
        return Passkey::class;
    }
}
```

The container builds it: its constructor takes `Webauthn`, `PasskeyChallenges` and, optionally, a `LoggerInterface`
that receives the reason of every refusal.

## The routes

| Route (paths are the application's) | Method | Answer |
|---|---|---|
| `POST /account/passkeys/challenge` (signed in) | `enrolOptions($ownerId, $userHandle, $userName, $userDisplayName, $request)` | the creation options, an array to answer as JSON |
| `POST /account/passkeys` (signed in) | `enrol($ownerId, $request->getParsedBody(), $request)` | the stored passkey, `null` when refused |
| `GET /account/passkeys` (signed in) | `queryPasskeys($ownerId)` | the query of the passkeys of the owner |
| `DELETE /account/passkeys/{id}` (signed in) | `remove($ownerId, $id)` | `true` when removed, `false` when unknown or of another owner |
| `POST /auth/passkeys/challenge` | `loginOptions($request)` | the request options, an array to answer as JSON |
| `POST /auth/passkeys/token` | `verify($request->getParsedBody(), $request)`, or the login middleware | the passkey that signed, `null` when refused |

A handler of the application, here the enrolment:

```php
namespace App\Handlers\Passkeys;

use App\Services\PasskeyCeremonies;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class Create implements RequestHandlerInterface
{
    public function __construct(
        private readonly PasskeyCeremonies $passkeyCeremonies,
        private readonly ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $request->getAttribute('userId');
        $passkey = $this->passkeyCeremonies->enrol($userId, $request->getParsedBody(), $request);
        if ($passkey === null) {
            $response = $this->responseFactory->createResponse(422);
        } else {
            $response = $this->responseFactory->createResponse(201);
        }

        return $response;
    }
}
```

The owner (`$userId` here) is the one of the session or the token of the application, never a value of the body.
A JSON body needs the request body parser of the application in front of the handler.

## Enrolment

`enrolOptions()` lists the passkeys of the owner, draws a challenge kept with the owner and the user handle, and
answers the creation options. The keys already enrolled are excluded: an authenticator that holds one refuses to create
a second.

The user handle is the identifier the authenticator keeps for this user, in base64url. It must not reveal anything
about the user; an internal id does:

```php
$userHandle = rtrim(strtr(base64_encode((string) $userId), '+/', '-_'), '=');
```

`enrol()` reads the body `{challenge, name, credential}` and:

1. takes the challenge from the cache or the session (`ChallengePurpose::Enrol`): it serves once;
2. refuses a challenge issued for another owner;
3. verifies the registration;
4. stores the passkey: owner, name of the body, credential id, public key, user handle of the challenge, counter,
   transports, AAGUID, active.

The AAGUID made of zeros is the one of an authenticator that does not tell its model: it is stored as `null`, clearer
than an identifier that names nobody.

## List and removal

`queryPasskeys()` answers the query, not executed: the handler orders, pages and reads it with `each()`.
`remove()` checks the owner before deleting: the id of a passkey is not a secret.

## Login

`loginOptions()` draws a challenge without owner and answers the request options. No key is announced: the
authenticator offers the ones it holds for this domain, and naming them would tell a stranger which accounts exist.

`verify()` reads the body `{challenge, credential}` and:

1. takes the challenge from the cache or the session (`ChallengePurpose::Login`): it serves once;
2. finds the passkey by the credential id, and refuses it when unknown or inactive;
3. verifies the signature against the public key and the counter of the passkey;
4. saves the new counter, and answers the passkey.

The handler that signs in can call `verify()` itself, or sit behind the login middleware, which calls it: see
[middleware.md](middleware.md). An owner the application has blocked is refused by that handler.

## What the options ask

| | Value |
|---|---|
| algorithms | EdDSA (-8), ES256 (-7), RS256 (-257), in this order (`Webauthn::ALGORITHMS`) |
| user verification | required: the authenticator asks for the PIN, the fingerprint or the face |
| resident key | required: the key is discoverable, a login needs no user name |
| attestation | none: the hardware is not judged, the key is recognised |
| extensions | `credProps` at enrolment |
| relying party name | empty: `web-auth/webauthn-lib` 5.3 sends the relying party identifier in its place |

## The building blocks

The ceremonies are built on two services the application can also call directly.

```php
use Blackcube\Webauthn\Enums\ChallengePurpose;

$challenge = $passkeyChallenges->issue(ChallengePurpose::Enrol, $userId, $userHandle);   // the owner and the user handle are kept with it
$challenge = $passkeyChallenges->issue(ChallengePurpose::Login);                         // login: no owner yet

$pendingChallenge = $passkeyChallenges->take($challenge, ChallengePurpose::Enrol);
```

`issue()` draws `challengeLength` random bytes, keeps them `challengeTtl` seconds and answers the challenge in
base64url. `take()` removes it and answers a `PendingChallenge` (`getUserId()`, `getUserHandle()`), or `null` when the
challenge is unknown, expired, already taken, or issued for the other purpose. A challenge serves once, whether the
ceremony is verified or not.

| `Webauthn` | |
|---|---|
| `getCreationOptions($challenge, $userHandle, $userName, $userDisplayName, $enrolledCredentials, $request)` | the creation options |
| `getRequestOptions($challenge, $request)` | the request options |
| `verifyRegistration($credential, $challenge, $userHandle, $request)` | the record of the new key, `null` when refused |
| `verifyAuthentication($credential, $challenge, $credentialRecord, $request)` | the record with its new counter, `null` when refused |
| `createCredentialRecord(...)` | the record of a stored key, from its columns |

## What is refused

The ceremonies answer `null` (or `false` for `remove()`) and log the reason as a warning:

| Ceremony | Refused |
|---|---|
| enrolment | a body without challenge or credential, a challenge unknown, expired or already taken, a challenge issued for another owner, another origin, another relying party identifier, a login posted in its place |
| removal | an unknown passkey, a passkey of another owner |
| login | a body without challenge or credential, a challenge unknown, expired or already taken, an unknown or inactive passkey, another origin, an altered signature, a counter not above the stored one, an enrolment posted in its place |

A counter at 0 on both sides is not checked (`web-auth/webauthn-lib`, `CheckCounter`): many authenticators never
count. A passkey that cannot be written is logged as an error and refused.
