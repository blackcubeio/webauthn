# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

## [2.0.0] - 2026-12-22

### Changed

- The major version follows the Blackcube 2.0.0 packages.
- `PasskeyChallenges::__construct()` receives the `Yiisoft\Session\SessionInterface` of the container, between the
  cache and the `WebauthnConfig`.

### Fixed

- Without a cache (the `ArrayCache` `yiisoft/cache` defines by default), the challenges were lost at the end of the
  request that issued them, and every enrolment and login was refused: `PasskeyChallenges` now keeps them in the
  session, with their lifetime. It receives the `Psr\SimpleCache\CacheInterface` and the
  `Yiisoft\Session\SessionInterface` of the container; requires `yiisoft/session` and `psr/simple-cache`.

## [1.0.0] - 2026-12-22

Initial release.

- `AbstractPasskeyCeremonies`: the code of the passkey routes, `enrolOptions()`, `enrol()`, `queryPasskeys()`,
  `remove()`, `loginOptions()`, `verify()`; the application gives its passkey class (`getPasskeyClass()`) and calls,
  in each of its handlers, the method of the route.
- `Webauthn`: registration and login options in the JSON forms of the browser API (`getCreationOptions`,
  `getRequestOptions`), their verification (`verifyRegistration`, `verifyAuthentication`), and the record of a stored
  key (`createCredentialRecord`); EdDSA, ES256 and RS256; user verification required, discoverable keys, no
  attestation, `credProps` asked at enrolment.
- `WebauthnConfig`: relying party identifier and origin, from the params or from the request; timeout, challenge
  length and lifetime.
- `PasskeyChallenges`: single-use challenges bound to their purpose (`ChallengePurpose::Enrol`, `Login`), to their
  owner and to the user handle of an enrolment, kept in the cache of the application (`yiisoft/cache`).
- `PasskeyInterface` and `AbstractPasskey`: the passkey model, everything but its owner, which the application maps
  on its own column.
- `AbstractPasskeyMiddleware`: PSR-15 login middleware built on `verify()`; the application says how to refuse, its
  handler receives the verified passkey.
- `webauthn:refreshDevices <path>`: the AAGUID registry shipped in the package, icons written in the given directory,
  models in `passkeyDevices` (`PasskeyDevice`).
- Samples to copy: the migrations of `passkeys` and `passkeyDevices`, a `Passkey` model, a `PasskeyCeremonies`, a
  `PasskeyMiddleware`.
- Yii configuration plugin: `WebauthnConfig` from the `blackcube/webauthn` params, the console command.
- Documentation: `docs/` for developers, `llm-doc/` for LLMs, shipped in the package.
- Tested against reference ceremonies captured with Chromium and verified by `@simplewebauthn/server`, on a real
  database and a real Redis, no mock. PHP 8.2 or later.
