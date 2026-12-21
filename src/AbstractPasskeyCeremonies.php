<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yiisoft\ActiveRecord\ActiveQueryInterface;

/**
 * The passkey routes, written once: each handler of the application calls the method of its route and answers what
 * it wants (status, token, session). Enrolment: enrolOptions() then enrol(); the list and the removal: queryPasskeys()
 * and remove(); login: loginOptions() then verify(). The bodies are those aurelia-webauthn posts: {challenge, name,
 * credential} for an enrolment, {challenge, credential} for a login.
 *
 * The application extends this class and gives its passkey class (getPasskeyClass). Every step is public or
 * protected and can be overridden.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
abstract class AbstractPasskeyCeremonies
{
    /**
     * The AAGUID of an authenticator that does not tell its model: stored as null.
     */
    protected const EMPTY_AAGUID = '00000000-0000-0000-0000-000000000000';

    protected readonly LoggerInterface $logger;

    public function __construct(
        protected readonly Webauthn $webauthn,
        protected readonly PasskeyChallenges $passkeyChallenges,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * The registration options for this owner: a challenge is drawn and kept with the owner and the user handle,
     * and the passkeys the owner already holds are excluded.
     *
     * @param string $userHandle the identifier of the user as the authenticator keeps it, base64url
     * @return array<string, mixed>
     */
    public function enrolOptions(
        int|string $ownerId,
        string $userHandle,
        string $userName,
        string $userDisplayName,
        ?ServerRequestInterface $request = null,
    ): array {
        $enrolledCredentials = [];
        $passkeysQuery = $this->queryPasskeys($ownerId);

        /** @var PasskeyInterface $passkey */
        foreach ($passkeysQuery->each() as $passkey) {
            $enrolledCredentials[] = [
                'id' => $passkey->getId(),
                'transports' => $this->splitTransports($passkey),
            ];
        }
        $challenge = $this->passkeyChallenges->issue(ChallengePurpose::Enrol, $ownerId, $userHandle);

        return $this->webauthn->getCreationOptions(
            $challenge,
            $userHandle,
            $userName,
            $userDisplayName,
            $enrolledCredentials,
            $request
        );
    }

    /**
     * Enrols the passkey of the body for this owner: the challenge is taken, it must have been issued for this
     * owner, the registration is verified, then the passkey is stored. Null when it is refused: the reason goes to
     * the log.
     *
     * @param array<string, mixed>|object|null $body the parsed body, {challenge, name, credential}
     */
    public function enrol(
        int|string $ownerId,
        array|object|null $body,
        ?ServerRequestInterface $request = null,
    ): ?PasskeyInterface {
        $enrolledPasskey = null;
        $challenge = null;
        $credential = null;
        $name = '';
        if (is_array($body) === true) {
            $challenge = $body['challenge'] ?? null;
            $credential = $body['credential'] ?? null;
            if (is_string($body['name'] ?? null) === true) {
                $name = $body['name'];
            }
        }

        if (is_string($challenge) === false || is_array($credential) === false) {
            $this->logger->warning('Passkey enrolment refused: the body carries no challenge and credential');
        } else {
            $pendingChallenge = $this->passkeyChallenges->take($challenge, ChallengePurpose::Enrol);
            if ($pendingChallenge === null) {
                $this->logger->warning('Passkey enrolment refused: no pending challenge');
            } elseif ($pendingChallenge->getUserId() !== $ownerId || $pendingChallenge->getUserHandle() === null) {
                $this->logger->warning('Passkey enrolment refused: the challenge was issued for another owner');
            } else {
                $credentialRecord = $this->webauthn->verifyRegistration(
                    $credential,
                    $challenge,
                    $pendingChallenge->getUserHandle(),
                    $request
                );
                if ($credentialRecord !== null) {
                    $passkeyClass = $this->getPasskeyClass();
                    $passkey = new $passkeyClass();
                    $aaguid = $credentialRecord->aaguid->toRfc4122();
                    if ($aaguid === static::EMPTY_AAGUID) {
                        $aaguid = null;
                    }
                    $passkey->setOwnerId($ownerId);
                    $passkey->setId($this->encodeBase64Url($credentialRecord->publicKeyCredentialId));
                    $passkey->setName($name);
                    $passkey->setType($credentialRecord->type);
                    $passkey->setAttestationType($credentialRecord->attestationType);
                    $passkey->setAaguid($aaguid);
                    $passkey->setCredentialPublicKey($this->encodeBase64Url($credentialRecord->credentialPublicKey));
                    $passkey->setUserHandle($pendingChallenge->getUserHandle());
                    $passkey->setCounter($credentialRecord->counter);
                    $passkey->setTransports(implode(',', $credentialRecord->transports));
                    $passkey->setActive(true);
                    try {
                        $passkey->save();
                        $enrolledPasskey = $passkey;
                    } catch (\Throwable $exception) {
                        $this->logger->error('Passkey enrolment refused: the passkey was not stored', [
                            'exception' => $exception,
                        ]);
                    }
                }
            }
        }

        return $enrolledPasskey;
    }

    /**
     * The passkeys of this owner.
     */
    public function queryPasskeys(int|string $ownerId): ActiveQueryInterface
    {
        $passkeyClass = $this->getPasskeyClass();

        return $passkeyClass::queryByOwnerId($ownerId);
    }

    /**
     * Removes a passkey of this owner. False when the passkey is unknown or belongs to another owner: the reason goes
     * to the log.
     *
     * @param string $credentialId the credential identifier, base64url
     */
    public function remove(int|string $ownerId, string $credentialId): bool
    {
        $removed = false;
        $passkeyClass = $this->getPasskeyClass();
        $passkey = $passkeyClass::getById($credentialId);
        if ($passkey === null || $passkey->getOwnerId() !== $ownerId) {
            $this->logger->warning('Passkey removal refused: ' . $credentialId . ' is not a passkey of this owner');
        } else {
            $removed = $passkey->delete() === 1;
        }

        return $removed;
    }

    /**
     * The login options: a challenge is drawn and kept, no passkey is announced.
     *
     * @return array<string, mixed>
     */
    public function loginOptions(?ServerRequestInterface $request = null): array
    {
        $challenge = $this->passkeyChallenges->issue(ChallengePurpose::Login);

        return $this->webauthn->getRequestOptions($challenge, $request);
    }

    /**
     * Verifies the login of the body: the challenge is taken, the passkey must be known and active, the signature is
     * verified, then the new counter is saved. The passkey that signed, or null when the login is refused: the reason
     * goes to the log.
     *
     * @param array<string, mixed>|object|null $body the parsed body, {challenge, credential}
     */
    public function verify(array|object|null $body, ?ServerRequestInterface $request = null): ?PasskeyInterface
    {
        $verifiedPasskey = null;
        $challenge = null;
        $credential = null;
        if (is_array($body) === true) {
            $challenge = $body['challenge'] ?? null;
            $credential = $body['credential'] ?? null;
        }

        if (is_string($challenge) === false || is_array($credential) === false || is_string($credential['id'] ?? null) === false) {
            $this->logger->warning('Passkey login refused: the body carries no challenge and credential');
        } else {
            $pendingChallenge = $this->passkeyChallenges->take($challenge, ChallengePurpose::Login);
            $passkey = null;
            if ($pendingChallenge === null) {
                $this->logger->warning('Passkey login refused: no pending challenge');
            } else {
                $passkeyClass = $this->getPasskeyClass();
                $passkey = $passkeyClass::getById($credential['id']);
            }

            if ($pendingChallenge !== null && ($passkey === null || $passkey->isActive() === false)) {
                $this->logger->warning('Passkey login refused: unknown or inactive passkey ' . $credential['id']);
            } elseif ($passkey !== null) {
                $credentialRecord = $this->webauthn->createCredentialRecord(
                    $passkey->getId(),
                    $passkey->getCredentialPublicKey(),
                    $passkey->getUserHandle(),
                    $passkey->getCounter(),
                    $this->splitTransports($passkey),
                    $passkey->getAaguid(),
                    $passkey->getType(),
                    $passkey->getAttestationType()
                );
                $checkedCredentialRecord = $this->webauthn->verifyAuthentication(
                    $credential,
                    $challenge,
                    $credentialRecord,
                    $request
                );
                if ($checkedCredentialRecord !== null) {
                    $passkey->setCounter($checkedCredentialRecord->counter);
                    try {
                        $passkey->save();
                        $verifiedPasskey = $passkey;
                    } catch (\Throwable $exception) {
                        $this->logger->error('Passkey login refused: the counter of ' . $credential['id'] . ' was not saved', [
                            'exception' => $exception,
                        ]);
                    }
                }
            }
        }

        return $verifiedPasskey;
    }

    /**
     * The passkey class of the application, which implements PasskeyInterface.
     *
     * @return class-string<PasskeyInterface>
     */
    abstract protected function getPasskeyClass(): string;

    /**
     * The transports of a passkey, as the options and the credential record take them.
     *
     * @return string[]
     */
    protected function splitTransports(PasskeyInterface $passkey): array
    {
        $transports = [];
        if ($passkey->getTransports() !== '') {
            $transports = explode(',', $passkey->getTransports());
        }

        return $transports;
    }

    protected function encodeBase64Url(string $bytes): string
    {
        $base64Bytes = strtr(base64_encode($bytes), '+/', '-_');

        return rtrim($base64Bytes, '=');
    }
}
