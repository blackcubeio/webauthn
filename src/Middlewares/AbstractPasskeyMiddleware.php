<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Middlewares;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Blackcube\Webauthn\PasskeyChallenges;
use Blackcube\Webauthn\Webauthn;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Passkey login, set in front of the application handler that signs the user in. The body carries the challenge
 * and the credential the browser signed ({challenge, credential}); the challenge is taken from the cache, the
 * signature verified against the stored passkey, its counter saved, then the passkey is handed to the handler in the
 * request attribute passkey. Anything wrong is refused by refuse(), whatever the cause.
 *
 * The application extends this class: it finds its passkey (getPasskey) and says how to refuse (refuse). Every step
 * is protected and can be overridden.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
abstract class AbstractPasskeyMiddleware implements MiddlewareInterface
{
    protected const PASSKEY_ATTRIBUTE = 'passkey';

    protected readonly LoggerInterface $logger;

    public function __construct(
        protected readonly Webauthn $webauthn,
        protected readonly PasskeyChallenges $passkeyChallenges,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $passkey = $this->verify($request);
        if ($passkey === null) {
            $response = $this->refuse($request);
        } else {
            $response = $handler->handle($this->withPasskey($request, $passkey));
        }

        return $response;
    }

    /**
     * The passkey that signed the login, its counter saved, or null when the login is refused.
     */
    protected function verify(ServerRequestInterface $request): ?PasskeyInterface
    {
        $verifiedPasskey = null;
        $body = $request->getParsedBody();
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
                $passkey = $this->getPasskey($credential['id']);
            }

            if ($pendingChallenge !== null && ($passkey === null || $passkey->isActive() === false)) {
                $this->logger->warning('Passkey login refused: unknown or inactive passkey ' . $credential['id']);
            } elseif ($passkey !== null) {
                $transports = [];
                if ($passkey->getTransports() !== '') {
                    $transports = explode(',', $passkey->getTransports());
                }
                $credentialRecord = $this->webauthn->createCredentialRecord(
                    $passkey->getId(),
                    $passkey->getCredentialPublicKey(),
                    $passkey->getUserHandle(),
                    $passkey->getCounter(),
                    $transports,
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
                    $passkey->save();
                    $verifiedPasskey = $passkey;
                }
            }
        }

        return $verifiedPasskey;
    }

    /**
     * The request handed to the application handler, the verified passkey in the attribute passkey.
     */
    protected function withPasskey(ServerRequestInterface $request, PasskeyInterface $passkey): ServerRequestInterface
    {
        return $request->withAttribute(static::PASSKEY_ATTRIBUTE, $passkey);
    }

    /**
     * The application passkey for this credential identifier (base64url), or null when it does not know it.
     */
    abstract protected function getPasskey(string $credentialId): ?PasskeyInterface;

    /**
     * The answer to a refused login. One single answer, whatever the cause: the cause is in the log.
     */
    abstract protected function refuse(ServerRequestInterface $request): ResponseInterface;
}
