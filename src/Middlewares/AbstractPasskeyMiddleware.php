<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Middlewares;

use Blackcube\Webauthn\AbstractPasskeyCeremonies;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Passkey login, set in front of the application handler that signs the user in. The body carries the challenge
 * and the credential the browser signed ({challenge, credential}); the login is verified by the ceremonies of the
 * application (verify), then the passkey is handed to the handler in the request attribute passkey. Anything wrong
 * is refused by refuse(), whatever the cause.
 *
 * The application extends this class: it gives its ceremonies and says how to refuse (refuse). Every step is
 * protected and can be overridden.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
abstract class AbstractPasskeyMiddleware implements MiddlewareInterface
{
    protected const PASSKEY_ATTRIBUTE = 'passkey';

    public function __construct(
        protected readonly AbstractPasskeyCeremonies $passkeyCeremonies,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $passkey = $this->passkeyCeremonies->verify($request->getParsedBody(), $request);
        if ($passkey === null) {
            $response = $this->refuse($request);
        } else {
            $response = $handler->handle($this->withPasskey($request, $passkey));
        }

        return $response;
    }

    /**
     * The request handed to the application handler, the verified passkey in the attribute passkey.
     */
    protected function withPasskey(ServerRequestInterface $request, PasskeyInterface $passkey): ServerRequestInterface
    {
        return $request->withAttribute(static::PASSKEY_ATTRIBUTE, $passkey);
    }

    /**
     * The answer to a refused login. One single answer, whatever the cause: the cause is in the log.
     */
    abstract protected function refuse(ServerRequestInterface $request): ResponseInterface;
}
