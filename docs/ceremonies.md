# The ceremonies

Three classes, all built by the container:

| Class | Role |
|---|---|
| `Webauthn` | the options the browser gives the authenticator, and the verification of what it returns |
| `WebauthnConfig` | relying party identifier, origin, timeout, challenge length and lifetime (see [installation.md](installation.md)) |
| `PasskeyChallenges` | the challenges waiting for their ceremony, in the cache of the application |

Everything crosses the wire in the JSON forms of the browser API (`PublicKeyCredentialCreationOptionsJSON`,
`RegistrationResponseJSON`…), bytes in base64url. The browser side decodes them into the native options and sends back
what the authenticator returned in the same form: `@blackcube/aurelia-webauthn` does it for an Aurelia 2 application.

## What the options ask

| | Value |
|---|---|
| algorithms | EdDSA (-8), ES256 (-7), RS256 (-257), in this order (`Webauthn::ALGORITHMS`) |
| user verification | required: the authenticator asks for the PIN, the fingerprint or the face |
| resident key | required: the key is discoverable, a login needs no user name |
| attestation | none: the hardware is not judged, the key is recognised |
| extensions | `credProps` at enrolment |
| relying party name | empty: `web-auth/webauthn-lib` 5.3 sends the relying party identifier in its place |

## The challenges

```php
use Blackcube\Webauthn\Enums\ChallengePurpose;

$challenge = $passkeyChallenges->issue(ChallengePurpose::Enrol, $userId);   // enrolment: the owner is kept with it
$challenge = $passkeyChallenges->issue(ChallengePurpose::Login);            // login: no owner yet

$pendingChallenge = $passkeyChallenges->take($challenge, ChallengePurpose::Enrol);
```

`issue()` draws `challengeLength` random bytes, keeps them `challengeTtl` seconds and answers the challenge in
base64url. `take()` removes it and answers a `PendingChallenge` (`getUserId()`), or `null` when the challenge is
unknown, expired, already taken, or issued for the other purpose. A challenge serves once, whether the ceremony is
verified or not.

## Enrolment

The user is signed in: the application knows `$userId`. The user handle is the identifier the authenticator keeps for
this user, in base64url; it must not reveal anything about the user, an internal id does.

```php
// 1. the browser asks for the options
$userHandle = rtrim(strtr(base64_encode((string) $userId), '+/', '-_'), '=');
$enrolledCredentials = [];
$passkeysQuery = Passkey::queryByOwnerId($userId);
/** @var Passkey $passkey */
foreach ($passkeysQuery->each() as $passkey) {
    $transports = [];
    if ($passkey->getTransports() !== '') {
        $transports = explode(',', $passkey->getTransports());
    }
    $enrolledCredentials[] = [
        'id' => $passkey->getId(),
        'transports' => $transports,
    ];
}
$challenge = $passkeyChallenges->issue(ChallengePurpose::Enrol, $userId);
$creationOptions = $webauthn->getCreationOptions(
    $challenge,
    $userHandle,
    $userName,
    $userDisplayName,
    $enrolledCredentials,
    $request
);
```

The keys already enrolled are excluded: an authenticator that holds one refuses to create a second.

```php
// 2. the browser posts {challenge, name, credential}
$pendingChallenge = $passkeyChallenges->take($body['challenge'], ChallengePurpose::Enrol);
$credentialRecord = null;
if ($pendingChallenge !== null && $pendingChallenge->getUserId() === $userId) {
    $credentialRecord = $webauthn->verifyRegistration(
        $body['credential'],
        $body['challenge'],
        $userHandle,
        $userName,
        $userDisplayName,
        $request
    );
}

if ($credentialRecord !== null) {
    $aaguid = $credentialRecord->aaguid->toRfc4122();
    $passkey = new Passkey();
    $passkey->setId(rtrim(strtr(base64_encode($credentialRecord->publicKeyCredentialId), '+/', '-_'), '='));
    $passkey->setName($body['name']);
    $passkey->setOwnerId($userId);
    $passkey->setType($credentialRecord->type);
    $passkey->setAttestationType($credentialRecord->attestationType);
    $passkey->setAaguid($aaguid === '00000000-0000-0000-0000-000000000000' ? null : $aaguid);
    $passkey->setCredentialPublicKey(rtrim(strtr(base64_encode($credentialRecord->credentialPublicKey), '+/', '-_'), '='));
    $passkey->setUserHandle($userHandle);
    $passkey->setCounter($credentialRecord->counter);
    $passkey->setTransports(implode(',', $credentialRecord->transports));
    $passkey->save();
}
```

A challenge taken for another user is refused like an unknown one. The AAGUID made of zeros is the one of an
authenticator that does not tell its model: storing `null` is clearer than an identifier that names nobody.

## Login

```php
// 1. the browser asks for the options
$challenge = $passkeyChallenges->issue(ChallengePurpose::Login);
$requestOptions = $webauthn->getRequestOptions($challenge, $request);
```

No key is announced: the authenticator offers the ones it holds for this domain, and naming them would tell a stranger
which accounts exist.

```php
// 2. the browser posts {challenge, credential}
```

The verification is the job of the login middleware: see [middleware.md](middleware.md). Without it, the steps are
`take($challenge, ChallengePurpose::Login)`, the passkey found by `$credential['id']`,
`createCredentialRecord()` from its columns, `verifyAuthentication()`, then the new counter saved.

## What is refused

`verifyRegistration()` and `verifyAuthentication()` answer `null` and log the reason as a warning:

| Ceremony | Refused |
|---|---|
| enrolment | another challenge, another origin, another relying party identifier, a login posted in its place |
| login | another challenge, another origin, an altered signature, a counter not above the stored one, an enrolment posted in its place |

A counter at 0 on both sides is not checked (`web-auth/webauthn-lib`, `CheckCounter`): many authenticators never
count.
