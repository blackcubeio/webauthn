# Documentation — blackcube/webauthn

A passkey is a key pair kept by an authenticator (the phone, the computer, a security key). At enrolment, the
authenticator creates the pair and gives the public key to the server; at login, it signs a challenge drawn by the
server, and the server checks the signature with the public key it kept. No password crosses the wire.

This package is what a Yii3 application adds to offer passkeys: the code of the passkey routes (enrolment, list,
removal, login), the challenges, a passkey model, a login middleware, and the catalogue of authenticator models. The
application keeps the rest: its routes and handlers, its users, how it signs a user in.

## What this package gives you

```
  browser                                          handler of the application → PasskeyCeremonies
  enrolment (signed-in user)
    asks for options                     →  enrolOptions(userId, userHandle, …)   → creation options (JSON)
    navigator.credentials.create()
    posts {challenge, name, credential}  →  enrol(userId, body)                   → a Passkey saved
  list, removal (signed-in user)         →  queryPasskeys(userId), remove(userId, id)
  login
    asks for options                     →  loginOptions()                        → request options (JSON)
    navigator.credentials.get()
    posts {challenge, credential}        →  verify(body), or PasskeyMiddleware     → the Passkey, counter saved
                                            → session or token of the application
```

## Contents

| File | Topic |
|---|---|
| [installation.md](installation.md) | Install, the configuration plugin, the params, the cache or the session, the samples, the tests |
| [ceremonies.md](ceremonies.md) | `AbstractPasskeyCeremonies`, the routes; `Webauthn`, `WebauthnConfig`, `PasskeyChallenges` beneath |
| [passkeys.md](passkeys.md) | `PasskeyInterface`, `AbstractPasskey`, the sample table and model |
| [middleware.md](middleware.md) | `AbstractPasskeyMiddleware`: the login in front of a handler, what the application writes |
| [devices.md](devices.md) | The command `webauthn:refreshDevices`, `PasskeyDevice`, showing the model of a passkey |

## When to use what

| You want to… | Use |
|---|---|
| Let a signed-in user add a passkey | `enrolOptions()`, then `enrol()`, of your `PasskeyCeremonies` |
| Let a user sign in with a passkey | `loginOptions()`, then `verify()` or your `PasskeyMiddleware` in front of your handler |
| List or remove the passkeys of a user | `queryPasskeys($userId)`, `remove($userId, $id)` |
| Show the model of an authenticator | `webauthn:refreshDevices <path>` once, then `PasskeyDevice::getByAaguid($passkey->getAaguid())` |
| Change a step | extend the class: every member is `protected`, nothing is `final` |

## Conventions

- **The package writes the routes, the application routes them.** The package declares no route and no handler: each
  handler of the application calls the method of its route and answers what it wants; the paths in these pages are
  examples.
- **Bytes travel in base64url**, without padding: challenges, credential ids, public keys, user handles. These are also
  the values stored in the table.
- **The challenge is the server's copy.** A verification takes the challenge from the cache (or the session), never
  the one the browser announces; it is removed at its first presentation, verified or not.
- **`null` is "refused".** `enrol()`, `verify()`, `verifyRegistration()`, `verifyAuthentication()`, `take()` answer
  `null`, never throw for a wrong ceremony; the reason goes to the log.
- **Same answers as the reference.** The tests replay ceremonies captured with Chromium and verified by
  `@simplewebauthn/server`: what it accepts is accepted, what it refuses is refused.
