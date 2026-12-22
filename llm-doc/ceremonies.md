# webauthn — Ceremonies

## AbstractPasskeyCeremonies

`abstract class AbstractPasskeyCeremonies` (`src/AbstractPasskeyCeremonies.php:33`): the code of the passkey routes. The application extends it with `getPasskeyClass()` and each of its handlers calls one method, then answers what it wants.

Constructor `(Webauthn $webauthn, PasskeyChallenges $passkeyChallenges, ?LoggerInterface $logger = null)`, all `protected readonly`, `NullLogger` when `null` (`:42-48`). Autowired by the container in the concrete class of the application.

| Method | Return | Lines |
|---|---|---|
| `enrolOptions(int\|string $ownerId, string $userHandle, string $userName, string $userDisplayName, ?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialCreationOptionsJSON) | `:57-84` |
| `enrol(int\|string $ownerId, array\|object\|null $body, ?ServerRequestInterface $request = null)` | `?PasskeyInterface` | `:93-156` |
| `queryPasskeys(int\|string $ownerId)` | `ActiveQueryInterface` (not executed) | `:161-166` |
| `remove(int\|string $ownerId, string $credentialId)` | `bool` | `:174-186` |
| `loginOptions(?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialRequestOptionsJSON) | `:193-198` |
| `verify(array\|object\|null $body, ?ServerRequestInterface $request = null)` | `?PasskeyInterface` | `:207-263` |
| `getPasskeyClass(): string` (abstract, protected) | `class-string<PasskeyInterface>` | `:270` |
| `splitTransports(PasskeyInterface)` (protected) | `string[]`, `''` → `[]` | `:277-285` |
| `encodeBase64Url(string $bytes)` (protected) | base64url without padding | `:287-292` |

`$body` is `$request->getParsedBody()`: `{challenge, name, credential}` for `enrol()`, `{challenge, credential}` for `verify()`.

### enrolOptions()

`queryPasskeys($ownerId)->each()` → `[['id' => …, 'transports' => splitTransports()], …]`; `issue(ChallengePurpose::Enrol, $ownerId, $userHandle)` (`:74`); `getCreationOptions(...)`.

### enrol()

| Step | Refusal log |
|---|---|
| body array with `challenge` string and `credential` array; `name` string or `''` | warning `Passkey enrolment refused: the body carries no challenge and credential` |
| `take($challenge, Enrol)` | warning `Passkey enrolment refused: no pending challenge` |
| `getUserId() !== $ownerId` or `getUserHandle() === null` (`:116`) | warning `Passkey enrolment refused: the challenge was issued for another owner` |
| `verifyRegistration($credential, $challenge, getUserHandle(), $request)` | logged by `Webauthn` |
| `new (getPasskeyClass())`, setters, `save()` in try/catch | error `Passkey enrolment refused: the passkey was not stored` |

Stored (measured on the 3 reference ceremonies, the values equal the reference credential): owner, `name` of the body, `id` = base64url(`publicKeyCredentialId`), `type`, `attestationType`, `aaguid` = `toRfc4122()`, `null` when `EMPTY_AAGUID` (`:38`, `:128-131`), `credentialPublicKey` = base64url, `userHandle` of the pending challenge (`:139`), `counter`, `transports` = `implode(',')` (`:141`), `active` true.

### remove()

`getPasskeyClass()::getById()`; `null` or `getOwnerId() !== $ownerId` → warning `Passkey removal refused: <id> is not a passkey of this owner`, `false`; else `delete() === 1`. Strict comparison: the owner given has the type of the model (`int` in the sample).

### verify()

| Step | Refusal log |
|---|---|
| body array with `challenge` string, `credential` array with string `id` | warning `Passkey login refused: the body carries no challenge and credential` |
| `take($challenge, Login)` | warning `Passkey login refused: no pending challenge` |
| `getPasskeyClass()::getById($credential['id'])`, `null` or `isActive() === false` | warning `Passkey login refused: unknown or inactive passkey <id>` |
| `createCredentialRecord()` from the columns, `verifyAuthentication()` | logged by `Webauthn` |
| `setCounter($record->counter)`, `save()` in try/catch | error `Passkey login refused: the counter of <id> was not saved` |

Answers the passkey with its new counter. The challenge is consumed before the passkey is read: a refused login cannot be retried with the same challenge.

## Webauthn

`new Webauthn(WebauthnConfig $webauthnConfig, LoggerInterface $logger)` (`src/Webauthn.php:70-78`); the serializer only knows the `none` attestation statement.

| Method | Return | Note |
|---|---|---|
| `getCreationOptions(string $challenge, string $userHandle, string $userName, string $userDisplayName, array $enrolledCredentials = [], ?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialCreationOptionsJSON) | `$enrolledCredentials`: `[['id' => base64url, 'transports' => string[]], …]` → `excludeCredentials` (`:89-107`) |
| `getRequestOptions(string $challenge, ?ServerRequestInterface $request = null)` | `array` (PublicKeyCredentialRequestOptionsJSON) | `allowCredentials` empty: discoverable keys (`:116-121`) |
| `verifyRegistration(array $credential, string $challenge, string $userHandle, ?ServerRequestInterface $request = null)` | `?CredentialRecord` | `$credential` = `RegistrationResponseJSON` as an array; the options are rebuilt with the user handle and empty names, the library reads only `user->id` (`:132-169`) |
| `verifyAuthentication(array $credential, string $challenge, CredentialRecord $credentialRecord, ?ServerRequestInterface $request = null)` | `?CredentialRecord` | the returned record carries the new `counter` (`:178-210`) |
| `createCredentialRecord(string $credentialId, string $credentialPublicKey, string $userHandle, int $counter, array $transports = [], ?string $aaguid = null, string $type = 'public-key', string $attestationType = 'none')` | `CredentialRecord` | all strings base64url except `aaguid` (RFC 4122) and `type`/`attestationType`; `null` aaguid → all zeros (`:218-244`) |

`$request` serves `WebauthnConfig::getRpId()`/`getOrigin()` when the params leave them `null`.

Options (`src/Webauthn.php:249-300`): `rp` = `{name: '', id: rpId}`, `pubKeyCredParams` from `ALGORITHMS`, `authenticatorSelection` = `{authenticatorAttachment: none preference, userVerification: required, residentKey: required}`, `attestation: none`, `extensions: {credProps: true}`, `timeout` = `WebauthnConfig::getTimeout()`. Verification (`:305-316`): allowed origin = `getOrigin($request)`, algorithm manager Ed25519 + ES256 + RS256.

## WebauthnConfig

`new WebauthnConfig(?string $rpId = null, ?string $origin = null, int $timeout = 60000, int $challengeLength = 32, int $challengeTtl = 120)` (`src/WebauthnConfig.php:26-33`).

| Method | Answer |
|---|---|
| `getRpId(?request)` | configured, else request host, else `localhost` (`:38-48`) |
| `getOrigin(?request)` | configured (trailing `/` removed), else request `scheme://host[:port]`, else `https://` + rpId (`:54-68`) |
| `getTimeout()`, `getChallengeLength()`, `getChallengeTtl()` | the constructor values |

## PasskeyChallenges

`new PasskeyChallenges(Psr\SimpleCache\CacheInterface $cache, Yiisoft\Session\SessionInterface $session, WebauthnConfig $webauthnConfig)` (`src/PasskeyChallenges.php:36-41`). The store is the cache, unless it is the `Yiisoft\Cache\ArrayCache` `yiisoft/cache` binds by default (no cache): then the session, key `webauthn_challenges` (`SESSION_KEY`), an array `cacheKey => ['userId', 'userHandle', 'expiresAt']` (`isCacheKept()`, `:133-136`).

| Method | Behaviour |
|---|---|
| `issue(ChallengePurpose $purpose, int\|string\|null $userId = null, ?string $userHandle = null): string` | `random_bytes(challengeLength)` → base64url, then `keepChallenge()` (`:50-61`) |
| `take(string $challenge, ChallengePurpose $purpose): ?PendingChallenge` | cache: `get(key)`, if an array `delete(key)`; session: the entry is removed from the array, refused when `expiresAt < time()`; then `new PendingChallenge($userId, $userHandle ?? null)`, else `null` (`:67-92`) |
| `keepChallenge()` (protected) | cache: `set(key, ['userId', 'userHandle'], challengeTtl)`; session: the expired entries dropped, the new one added with `expiresAt = time() + challengeTtl` (`:98-127`) |
| `isCacheKept()` (protected) | `false` when `$cache` is an `ArrayCache` (`:133-136`) |
| `buildCacheKey()` (protected) | `'webauthn_challenge_' . purpose . '_' . sha256(challenge)` (`:141-144`); no `:` nor `{}()/\@` — `RedisCache` refuses them; also the key in the session array |

`PendingChallenge` (`src/PendingChallenge.php:21`): `getUserId(): int|string|null` — the owner given to `issue()`; `getUserHandle(): ?string` (`:37`) — the user handle given to `issue()`, stored with the passkey.

## Refusals (tests/Unit/WebauthnCest.php, tests/Unit/PasskeyCeremoniesCest.php, against the reference)

| Ceremony | Refused (`null`) |
|---|---|
| registration | other challenge, other origin, other rpId (`Unexpected RP ID hash` in the reference), an assertion posted as a registration, a challenge issued for another owner, a challenge never issued, a challenge already taken, a body without credential |
| authentication | other challenge, other origin, altered signature, counter not above the stored one, an attestation posted as an assertion, a challenge already taken |

Counter rule of `web-auth/webauthn-lib` (`vendor/web-auth/webauthn-lib/src/CeremonyStep/CheckCounter.php:41`): not checked when both the stored and the response counters are 0.
