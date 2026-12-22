<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\EdDSA\Ed25519;
use Cose\Algorithm\Signature\RSA\RS256;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticationExtensions\AuthenticationExtensions;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;
use Webauthn\TrustPath\EmptyTrustPath;
use Webauthn\Util\Base64;

/**
 * The two WebAuthn ceremonies: the options the browser gives the authenticator, and the verification of what the
 * authenticator returns. Everything crosses the wire in the JSON forms of the browser API, bytes in base64url.
 *
 * User verification is required and the key is discoverable (resident), so that a login needs no user name. No
 * attestation is asked: the hardware is not judged, the key is recognised. A verification never trusts the challenge
 * the browser announces: the caller gives the one the server issued. The name of the relying party is left empty, as
 * web-auth/webauthn-lib 5.3 asks: it serializes the relying party identifier in its place.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class Webauthn
{
    /**
     * The COSE algorithms offered and verified, in order of preference (EdDSA, ES256, RS256).
     */
    public const ALGORITHMS = [
        Ed25519::ID,
        ES256::ID,
        RS256::ID,
    ];

    protected SerializerInterface $serializer;

    public function __construct(
        protected readonly WebauthnConfig $webauthnConfig,
        protected readonly LoggerInterface $logger,
    ) {
        $attestationStatementSupportManager = AttestationStatementSupportManager::create();
        $attestationStatementSupportManager->add(NoneAttestationStatementSupport::create());
        $serializerFactory = new WebauthnSerializerFactory($attestationStatementSupportManager);
        $this->serializer = $serializerFactory->create();
    }

    /**
     * The registration options, in their JSON form. The keys already enrolled are excluded: the authenticator that
     * holds one refuses to create a second.
     *
     * @param string $challenge the challenge issued by the server, base64url
     * @param string $userHandle the identifier of the user as the authenticator keeps it, base64url
     * @param array<array{id: string, transports: string[]}> $enrolledCredentials credential ids in base64url
     * @return array<string, mixed>
     */
    public function getCreationOptions(
        string $challenge,
        string $userHandle,
        string $userName,
        string $userDisplayName,
        array $enrolledCredentials = [],
        ?ServerRequestInterface $request = null,
    ): array {
        $creationOptions = $this->buildCreationOptions(
            $challenge,
            $userHandle,
            $userName,
            $userDisplayName,
            $enrolledCredentials,
            $request
        );

        return $this->toArray($creationOptions);
    }

    /**
     * The login options, in their JSON form. No key is announced: the authenticator offers the ones it holds for this
     * domain, and naming them would tell a stranger which accounts exist.
     *
     * @param string $challenge the challenge issued by the server, base64url
     * @return array<string, mixed>
     */
    public function getRequestOptions(string $challenge, ?ServerRequestInterface $request = null): array
    {
        $requestOptions = $this->buildRequestOptions($challenge, $request);

        return $this->toArray($requestOptions);
    }

    /**
     * Verifies a registration against the challenge the server issued for this user. Null when it does not verify:
     * the reason goes to the log. The options are rebuilt for the check with the user handle alone: the library reads
     * no other value of the user, the names stay empty.
     *
     * @param array<string, mixed> $credential the credential the browser returned, in its JSON form
     * @param string $challenge the challenge issued by the server, base64url
     * @param string $userHandle the identifier of the user as the authenticator keeps it, base64url
     */
    public function verifyRegistration(
        array $credential,
        string $challenge,
        string $userHandle,
        ?ServerRequestInterface $request = null,
    ): ?CredentialRecord {
        $credentialRecord = null;
        try {
            $publicKeyCredential = $this->toPublicKeyCredential($credential);
            $attestationResponse = $publicKeyCredential->response;
            if ($attestationResponse instanceof AuthenticatorAttestationResponse) {
                $creationOptions = $this->buildCreationOptions(
                    $challenge,
                    $userHandle,
                    '',
                    '',
                    [],
                    $request
                );
                $attestationValidator = AuthenticatorAttestationResponseValidator::create(
                    $this->buildCeremonyStepManagerFactory($request)->creationCeremony()
                );
                $credentialRecord = $attestationValidator->check(
                    $attestationResponse,
                    $creationOptions,
                    $this->webauthnConfig->getRpId($request)
                );
            } else {
                $this->logger->warning('WebAuthn registration refused: the credential is not a registration');
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('WebAuthn registration refused: ' . $exception->getMessage(), [
                'exception' => $exception,
            ]);
        }

        return $credentialRecord;
    }

    /**
     * Verifies a login: the signature of the challenge the server issued, against the enrolled key. Returns the
     * record with its new counter, or null when it does not verify: the reason goes to the log.
     *
     * @param array<string, mixed> $credential the credential the browser returned, in its JSON form
     * @param string $challenge the challenge issued by the server, base64url
     */
    public function verifyAuthentication(
        array $credential,
        string $challenge,
        CredentialRecord $credentialRecord,
        ?ServerRequestInterface $request = null,
    ): ?CredentialRecord {
        $checkedCredentialRecord = null;
        try {
            $publicKeyCredential = $this->toPublicKeyCredential($credential);
            $assertionResponse = $publicKeyCredential->response;
            if ($assertionResponse instanceof AuthenticatorAssertionResponse) {
                $requestOptions = $this->buildRequestOptions($challenge, $request);
                $assertionValidator = AuthenticatorAssertionResponseValidator::create(
                    $this->buildCeremonyStepManagerFactory($request)->requestCeremony()
                );
                $checkedCredentialRecord = $assertionValidator->check(
                    $credentialRecord,
                    $assertionResponse,
                    $requestOptions,
                    $this->webauthnConfig->getRpId($request),
                    $assertionResponse->userHandle
                );
            } else {
                $this->logger->warning('WebAuthn login refused: the credential is not a login');
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('WebAuthn login refused: ' . $exception->getMessage(), [
                'exception' => $exception,
            ]);
        }

        return $checkedCredentialRecord;
    }

    /**
     * The record of an enrolled key, rebuilt from what is stored: the values in base64url, as the JSON contract
     * carries them. An AAGUID left to null is the nil one: the authenticator did not disclose its model.
     *
     * @param string[] $transports
     */
    public function createCredentialRecord(
        string $credentialId,
        string $credentialPublicKey,
        string $userHandle,
        int $counter,
        array $transports = [],
        ?string $aaguid = null,
        string $type = PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
        string $attestationType = PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
    ): CredentialRecord {
        $authenticatorUuid = Uuid::fromString('00000000-0000-0000-0000-000000000000');
        if ($aaguid !== null) {
            $authenticatorUuid = Uuid::fromString($aaguid);
        }

        return CredentialRecord::create(
            Base64::decode($credentialId),
            $type,
            $transports,
            $attestationType,
            EmptyTrustPath::create(),
            $authenticatorUuid,
            Base64::decode($credentialPublicKey),
            Base64::decode($userHandle),
            $counter
        );
    }

    /**
     * @param array<array{id: string, transports: string[]}> $enrolledCredentials
     */
    protected function buildCreationOptions(
        string $challenge,
        string $userHandle,
        string $userName,
        string $userDisplayName,
        array $enrolledCredentials,
        ?ServerRequestInterface $request,
    ): PublicKeyCredentialCreationOptions {
        $credentialParameters = [];
        foreach (self::ALGORITHMS as $algorithm) {
            $credentialParameters[] = PublicKeyCredentialParameters::createPk($algorithm);
        }
        $excludedCredentials = [];
        foreach ($enrolledCredentials as $enrolledCredential) {
            $excludedCredentials[] = PublicKeyCredentialDescriptor::create(
                PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                Base64::decode($enrolledCredential['id']),
                $enrolledCredential['transports']
            );
        }

        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('', $this->webauthnConfig->getRpId($request)),
            PublicKeyCredentialUserEntity::create($userName, Base64::decode($userHandle), $userDisplayName),
            Base64::decode($challenge),
            $credentialParameters,
            AuthenticatorSelectionCriteria::create(
                AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_NO_PREFERENCE,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $excludedCredentials,
            $this->webauthnConfig->getTimeout(),
            AuthenticationExtensions::create([
                'credProps' => true,
            ])
        );
    }

    protected function buildRequestOptions(
        string $challenge,
        ?ServerRequestInterface $request,
    ): PublicKeyCredentialRequestOptions {
        return PublicKeyCredentialRequestOptions::create(
            Base64::decode($challenge),
            $this->webauthnConfig->getRpId($request),
            [],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            $this->webauthnConfig->getTimeout()
        );
    }

    /**
     * The ceremony steps: the origin is compared to the configured one, and the algorithms are those offered.
     */
    protected function buildCeremonyStepManagerFactory(?ServerRequestInterface $request): CeremonyStepManagerFactory
    {
        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManagerFactory->setAllowedOrigins([
            $this->webauthnConfig->getOrigin($request),
        ]);
        $ceremonyStepManagerFactory->setAlgorithmManager(
            Manager::create()->add(Ed25519::create(), ES256::create(), RS256::create())
        );

        return $ceremonyStepManagerFactory;
    }

    /**
     * @param array<string, mixed> $credential
     */
    protected function toPublicKeyCredential(array $credential): PublicKeyCredential
    {
        return $this->serializer->deserialize(
            json_encode($credential, JSON_THROW_ON_ERROR),
            PublicKeyCredential::class,
            'json'
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function toArray(PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options): array
    {
        $json = $this->serializer->serialize($options, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
        ]);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
