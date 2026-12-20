# Documentation — blackcube/webauthn

A passkey is a key pair kept by an authenticator (the phone, the computer, a security key). At enrolment, the
authenticator creates the pair and gives the public key to the server; at login, it signs a challenge drawn by the
server, and the server checks the signature with the public key it kept. No password crosses the wire.

This package is what a Yii3 application adds to offer passkeys: the options of the two ceremonies and their
verification, the challenges, a passkey model, a login middleware, and the catalogue of authenticator models. The
application keeps the rest: its routes, its users, how it signs a user in.

## What this package gives you

```
  browser                                        Yii3 application, with this package
  enrolment (signed-in user)
    asks for options               →  issue(Enrol, userId), getCreationOptions()     → creation options (JSON)
    navigator.credentials.create()
    posts {challenge, credential}  →  take(challenge, Enrol), verifyRegistration()   → a Passkey saved
  login
    asks for options               →  issue(Login), getRequestOptions()              → request options (JSON)
    navigator.credentials.get()
    posts {challenge, credential}  →  PasskeyMiddleware (verifies, saves the counter)
                                      → handler of the application, attribute passkey → session or token
```

## Contents

| File | Topic |
|---|---|
| [installation.md](installation.md) | Install, the configuration plugin, the params, the cache, the samples, the tests |
| [ceremonies.md](ceremonies.md) | `Webauthn`, `WebauthnConfig`, `PasskeyChallenges`: enrolment and login, step by step |
| [passkeys.md](passkeys.md) | `PasskeyInterface`, `AbstractPasskey`, the sample table and model |
| [middleware.md](middleware.md) | `AbstractPasskeyMiddleware`: the login, what it refuses, what the application writes |
| [devices.md](devices.md) | The command `webauthn:refreshDevices`, `PasskeyDevice`, showing the model of a passkey |

## When to use what

| You want to… | Use |
|---|---|
| Let a signed-in user add a passkey | `issue(ChallengePurpose::Enrol, $userId)` + `getCreationOptions()`, then `take()` + `verifyRegistration()` |
| Let a user sign in with a passkey | `issue(ChallengePurpose::Login)` + `getRequestOptions()`, then your `PasskeyMiddleware` in front of your handler |
| List or remove the passkeys of a user | `Passkey::queryByOwnerId($userId)`, `Passkey::getById($id)` then `delete()` |
| Show the model of an authenticator | `webauthn:refreshDevices <path>` once, then `PasskeyDevice::getByAaguid($passkey->getAaguid())` |
| Change a step | extend the class: every member is `protected`, nothing is `final` |

## Conventions

- **The application routes, the package verifies.** The package declares no route and no handler; the paths in these
  pages are examples.
- **Bytes travel in base64url**, without padding: challenges, credential ids, public keys, user handles. These are also
  the values stored in the table.
- **The challenge is the server's copy.** A verification takes the challenge from the cache, never the one the browser
  announces; it is removed at its first presentation, verified or not.
- **`null` is "refused".** `verifyRegistration()`, `verifyAuthentication()`, `take()` answer `null`, never throw for a
  wrong ceremony; the reason goes to the log.
- **Same answers as the reference.** The tests replay ceremonies captured with Chromium and verified by
  `@simplewebauthn/server`: what it accepts is accepted, what it refuses is refused.
