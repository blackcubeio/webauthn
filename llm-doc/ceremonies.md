# webauthn — Ceremonies

## Webauthn

`new Webauthn(WebauthnConfig $webauthnConfig, LoggerInterface $logger)` (`src/Webauthn.php:70-78`); the serializer only knows the `none` attestation statement.

| Method | Return | Note |
|---|---|---|
| `getCreationOptions(string $challenge, string $userHandle, string $userName, string $userDisplayName, array $enrolledCredentials = [], ?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialCreationOptionsJSON) | `$enrolledCredentials`: `[['id' => base64url, 'transports' => string[]], …]` → `excludeCredentials` |
| `getRequestOptions(string $challenge, ?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialRequestOptionsJSON) | `allowCredentials` empty: discoverable keys |
| `verifyRegistration(array $credential, string $challenge, string $userHandle, string $userName, string $userDisplayName, ?ServerRequestInterface $request = null)` | `?CredentialRecord` | `$credential` = `RegistrationResponseJSON` as an array; same user values as the options |
| `verifyAuthentication(array $credential, string $challenge, CredentialRecord $credentialRecord, ?ServerRequestInterface $request = null)` | `?CredentialRecord` | the returned record carries the new `counter` |
| `createCredentialRecord(string $credentialId, string $credentialPublicKey, string $userHandle, int $counter, array $transports = [], ?string $aaguid = null, string $type = 'public-key', string $attestationType = 'none')` | `CredentialRecord` | all strings base64url except `aaguid` (RFC 4122) and `type`/`attestationType`; `null` aaguid → all zeros (`src/Webauthn.php:219-245`) |

`$request` serves `WebauthnConfig::getRpId()`/`getOrigin()` when the params leave them `null`.

Options (`src/Webauthn.php:250-301`): `rp` = `{name: '', id: rpId}`, `pubKeyCredParams` from `ALGORITHMS`, `authenticatorSelection` = `{authenticatorAttachment: none preference, userVerification: required, residentKey: required}`, `attestation: none`, `extensions: {credProps: true}`, `timeout` = `WebauthnConfig::getTimeout()`. Verification (`:306-317`): allowed origin = `getOrigin($request)`, algorithm manager Ed25519 + ES256 + RS256.

## WebauthnConfig

`new WebauthnConfig(?string $rpId = null, ?string $origin = null, int $timeout = 60000, int $challengeLength = 32, int $challengeTtl = 120)` (`src/WebauthnConfig.php:26-33`).

| Method | Answer |
|---|---|
| `getRpId(?request)` | configured, else request host, else `localhost` (`:38-48`) |
| `getOrigin(?request)` | configured (trailing `/` removed), else request `scheme://host[:port]`, else `https://` + rpId (`:54-68`) |
| `getTimeout()`, `getChallengeLength()`, `getChallengeTtl()` | the constructor values |

## PasskeyChallenges

`new PasskeyChallenges(Yiisoft\Cache\CacheInterface $cache, WebauthnConfig $webauthnConfig)` (`src/PasskeyChallenges.php:32-36`); reads and writes through `$cache->psr()`.

| Method | Behaviour |
|---|---|
| `issue(ChallengePurpose $purpose, int\|string\|null $userId = null): string` | `random_bytes(challengeLength)` → base64url; `cache->psr()->set(key, ['userId' => $userId], challengeTtl)` (`:44-54`) |
| `take(string $challenge, ChallengePurpose $purpose): ?PendingChallenge` | `cache->psr()->get(key)`; if an array, `cache->psr()->delete(key)` and `new PendingChallenge($userId)`; else `null` (`:60-71`) |
| `buildCacheKey()` (protected) | `'webauthn_challenge_' . purpose . '_' . sha256(challenge)` (`:76-79`); no `:` nor `{}()/\@` — `RedisCache` refuses them |

`PendingChallenge::getUserId(): int|string|null` — the owner given to `issue()`; the caller compares it with the signed-in user at enrolment.

## Enrolment flow (application handlers)

1. Options: `$challenge = issue(ChallengePurpose::Enrol, $userId)`; `$userHandle` = base64url of an internal id (no personal data); `$enrolledCredentials` from `Passkey::queryByOwnerId($userId)` (transports split on `,`, empty string → `[]`); answer `getCreationOptions(...)`.
2. Completion, body `{challenge, name, credential}`: `take($challenge, Enrol)`; refuse when `null` or `getUserId() !== $userId`; `verifyRegistration($credential, $challenge, $userHandle, $userName, $userDisplayName, $request)`; refuse when `null`.
3. Store (measured on the 3 reference ceremonies, the values equal the reference credential): `id` = base64url(`$record->publicKeyCredentialId`), `credentialPublicKey` = base64url(`$record->credentialPublicKey`), `userHandle` = the one given, `counter` = `$record->counter`, `transports` = `implode(',', $record->transports)`, `type` = `$record->type`, `attestationType` = `$record->attestationType`, `aaguid` = `$record->aaguid->toRfc4122()`, `null` when `00000000-0000-0000-0000-000000000000`.

## Login flow

1. Options: `$challenge = issue(ChallengePurpose::Login)`; answer `getRequestOptions($challenge, $request)`.
2. Verification, body `{challenge, credential}`: `AbstractPasskeyMiddleware` (see `middleware.md`), which does `take(Login)` → `getPasskey($credential['id'])` → active check → `createCredentialRecord()` from the columns → `verifyAuthentication()` → `setCounter()` + `save()`.

## Refusals (tests/Unit/WebauthnCest.php, against the reference)

| Ceremony | Refused (`null`) |
|---|---|
| registration | other challenge, other origin, other rpId (`Unexpected RP ID hash` in the reference), an assertion posted as a registration |
| authentication | other challenge, other origin, altered signature, counter not above the stored one, an attestation posted as an assertion |

Counter rule of `web-auth/webauthn-lib` (`CeremonyStep/CheckCounter.php:41`): not checked when both the stored and the response counters are 0.
