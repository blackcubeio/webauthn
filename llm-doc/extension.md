# webauthn — Extension

The package is built to be extended, not configured: nothing is `final`, members are `protected`, the application writes the classes that know its users.

## What the application extends

| Class | Must implement | Can override |
|---|---|---|
| `AbstractPasskey` | `getOwnerId()`, `setOwnerId()`, `static queryByOwnerId()`, the owner property | `tableName()`, more columns and their accessors |
| `AbstractPasskeyCeremonies` | `getPasskeyClass()` | every route method (`enrolOptions()`, `enrol()`, `queryPasskeys()`, `remove()`, `loginOptions()`, `verify()`: other body shape, more checks), `splitTransports()`, `encodeBase64Url()`, `EMPTY_AAGUID` |
| `AbstractPasskeyMiddleware` | `refuse()` | `withPasskey()` (other attribute), `PASSKEY_ATTRIBUTE`, the constructor (inject what `refuse()` needs, forward the ceremonies to the parent) |
| `PasskeyDevice` | | `tableName()`, more columns |
| `RefreshDevicesCommand` | | `getPasskeyDeviceClass()` (its own `PasskeyDevice`), `readRegistry()` (another registry), `cleanIcons()`, `writeIcon()`, `saveDevices()`; register it under `webauthn:refreshDevices` in the console params of the application |
| `PasskeyChallenges` | | `CACHE_KEY_PREFIX` and `SESSION_KEY` (read through `static::`, `src/PasskeyChallenges.php:33-34`), `buildCacheKey()`, `keepChallenge()`, `isCacheKept()` (another rule for choosing the session), `issue()`, `take()`; `$cache`, `$session` and `$webauthnConfig` are protected (the tests add `keep()` on `keepChallenge()`) |
| `Webauthn` | | `buildCreationOptions()`, `buildRequestOptions()`, `buildCeremonyStepManagerFactory()` (origins, algorithms), `toPublicKeyCredential()`, `toArray()` |
| `WebauthnConfig` | | the getters (e.g. several origins from one setting) |

A class extended in the application is registered in its DI under the package class (`Webauthn::class`, `PasskeyChallenges::class`, `WebauthnConfig::class`) to replace it everywhere.

Limit measured in the code:
- `AbstractPasskey`: redeclaring `dateCreate`/`dateUpdate` in the child drops the date attributes.

## Changing the package

In this order:

1. A change of the JSON contract (option fields, body `{challenge, credential}`, base64url) is a change of the browser side too.
2. Change `src/`.
3. `vendor/bin/codecept run`: every reference ceremony is still accepted, every reference refusal still refused; new ceremonies come from `tests/Support/capture.cjs`, never by hand.
4. Document it in the page of `docs/` and the part of `llm-doc/` it belongs to, and in `README.md` if the table of topics changes.

Conventions of the existing code to copy: one exit per method (a result variable, one `return`), explicit comparisons (`=== true`, `!== null`), arrays developed one entry per line, string concatenation with spaced `.`, several writes in a `beginTransaction()`/`commit()`/`rollBack()`, a docblock that states the rule.

## Not extensible

| Element | Reason |
|---|---|
| encoding | base64url without padding, the browser API and the stored columns depend on it |
| the challenge compared | always the server's copy, taken once |
| routes, handlers, migrations played | none in the package: the application's; the package gives the code each handler calls |
| the owner type | `int\|string` in the contract; the column is the application's |
