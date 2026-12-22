<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The relying party: the domain passkeys are bound to, the origin the browser signs, and the ceremony settings. A
 * value left to null is taken from the request, so one configuration serves every host. There is no name: the
 * authenticator shows the relying party identifier (web-auth/webauthn-lib 5.3 deprecates the name).
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class WebauthnConfig
{
    public function __construct(
        protected readonly ?string $rpId = null,
        protected readonly ?string $origin = null,
        protected readonly int $timeout = 60000,
        protected readonly int $challengeLength = 32,
        protected readonly int $challengeTtl = 120,
    ) {
    }

    /**
     * The relying party identifier: the configured one, else the host of the request, else localhost.
     */
    public function getRpId(?ServerRequestInterface $request = null): string
    {
        $rpId = 'localhost';
        if ($this->rpId !== null) {
            $rpId = $this->rpId;
        } elseif ($request !== null) {
            $rpId = $request->getUri()->getHost();
        }

        return $rpId;
    }

    /**
     * The origin the browser signs and the verification compares: the configured one, else the scheme, host and port
     * of the request, else https on the relying party identifier.
     */
    public function getOrigin(?ServerRequestInterface $request = null): string
    {
        $origin = 'https://' . $this->getRpId($request);
        if ($this->origin !== null) {
            $origin = rtrim($this->origin, '/');
        } elseif ($request !== null) {
            $uri = $request->getUri();
            $origin = $uri->getScheme() . '://' . $uri->getHost();
            if ($uri->getPort() !== null) {
                $origin .= ':' . $uri->getPort();
            }
        }

        return $origin;
    }

    /**
     * The time left to the holder to use the authenticator, in milliseconds: the authenticator applies it.
     */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * The number of random bytes of a challenge.
     */
    public function getChallengeLength(): int
    {
        return $this->challengeLength;
    }

    /**
     * How long an issued challenge stays valid, in seconds: the time of the ceremony and of the round trip.
     */
    public function getChallengeTtl(): int
    {
        return $this->challengeTtl;
    }
}
