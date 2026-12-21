# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

The passkey routes are written in the package: the application gives its passkey class and calls, in each of its
handlers, the method of the route.

### Added

- `AbstractPasskeyCeremonies`: `enrolOptions()`, `enrol()`, `queryPasskeys()`, `remove()`, `loginOptions()`,
  `verify()`; the application implements `getPasskeyClass()`.
- `PasskeyChallenges::issue()` keeps the user handle of an enrolment (`$userHandle`), `PendingChallenge::getUserHandle()`
  gives it back.
- Sample `samples/Services/PasskeyCeremonies.php`.

### Changed

- `AbstractPasskeyMiddleware` verifies the login with the ceremonies: its constructor takes an
  `AbstractPasskeyCeremonies`; `getPasskey()`, `verify()` and the logger are removed, `refuse()` stays.
- `Webauthn::verifyRegistration()` no longer takes `$userName` and `$userDisplayName`: the verification reads only the
  user handle.

## [1.0.0] - 2026-12-21

Initial release.

- `Webauthn`: registration and login options in the JSON forms of the browser API (`getCreationOptions`,
  `getRequestOptions`), their verification (`verifyRegistration`, `verifyAuthentication`), and the record of a stored
  key (`createCredentialRecord`); EdDSA, ES256 and RS256; user verification required, discoverable keys, no
  attestation, `credProps` asked at enrolment.
- `WebauthnConfig`: relying party identifier and origin, from the params or from the request; timeout, challenge
  length and lifetime.
- `PasskeyChallenges`: single-use challenges bound to their purpose (`ChallengePurpose::Enrol`, `Login`) and to their
  owner, kept in the cache of the application (`yiisoft/cache`).
- `PasskeyInterface` and `AbstractPasskey`: the passkey model, everything but its owner, which the application maps
  on its own column.
- `AbstractPasskeyMiddleware`: PSR-15 login middleware; the application gives how to find a passkey and how to
  refuse, its handler receives the verified passkey.
- `webauthn:refreshDevices <path>`: the AAGUID registry shipped in the package, icons written in the given directory,
  models in `passkeyDevices` (`PasskeyDevice`).
- Samples to copy: the migrations of `passkeys` and `passkeyDevices`, a `Passkey` model, a `PasskeyMiddleware`.
- Yii configuration plugin: `WebauthnConfig` from the `blackcube/webauthn` params, the console command.
- Documentation: `docs/` for developers, `llm-doc/` for LLMs, shipped in the package.
- Tested against reference ceremonies captured with Chromium and verified by `@simplewebauthn/server`, on a real
  database and a real Redis, no mock. PHP 8.2 or later.
