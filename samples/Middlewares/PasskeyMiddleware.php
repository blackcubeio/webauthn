<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace App\Middlewares;

use App\Models\Passkey;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Blackcube\Webauthn\Middlewares\AbstractPasskeyMiddleware;
use Blackcube\Webauthn\PasskeyChallenges;
use Blackcube\Webauthn\Webauthn;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Sample passkey login of the application, set in front of its own sign-in handler, which reads the verified
 * passkey in the request attribute passkey and signs its owner in.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyMiddleware extends AbstractPasskeyMiddleware
{
    public function __construct(
        Webauthn $webauthn,
        PasskeyChallenges $passkeyChallenges,
        protected readonly ResponseFactoryInterface $responseFactory,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($webauthn, $passkeyChallenges, $logger);
    }

    protected function getPasskey(string $credentialId): ?PasskeyInterface
    {
        return Passkey::getById($credentialId);
    }

    protected function refuse(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responseFactory->createResponse(401);
    }
}
