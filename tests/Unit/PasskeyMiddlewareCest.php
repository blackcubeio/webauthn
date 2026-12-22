<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use App\Middlewares\PasskeyMiddleware;
use App\Models\Passkey;
use App\Services\PasskeyCeremonies;
use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\Interfaces\PasskeyInterface;
use Blackcube\Webauthn\Tests\Support\MysqlHelper;
use Blackcube\Webauthn\Tests\Support\ReferenceCeremonies;
use Blackcube\Webauthn\Tests\Support\ReferencePasskeyChallenges;
use Blackcube\Webauthn\Tests\Support\ReferencePasskeys;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\Webauthn;
use Blackcube\Webauthn\WebauthnConfig;
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequestFactory;
use Predis\Client;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use Yiisoft\Session\Session;
use Yiisoft\Cache\Redis\RedisCache;
use Yiisoft\Db\Connection\ConnectionProvider;

/**
 * Tests of the sample PasskeyMiddleware on the real test base and the local Redis: the reference logins go through
 * it to the handler with their passkey, every other one is refused before the handler.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyMiddlewareCest
{
    private static bool $migrated = false;

    public function _before(UnitTester $I): void
    {
        $mysqlHelper = new MysqlHelper();
        $db = $mysqlHelper->createConnection();
        ConnectionProvider::set($db);

        if (self::$migrated === false) {
            ReferencePasskeys::migrate($db);
            require_once dirname(__DIR__, 2) . '/samples/Services/PasskeyCeremonies.php';
            require_once dirname(__DIR__, 2) . '/samples/Middlewares/PasskeyMiddleware.php';
            self::$migrated = true;
        }
    }

    public function testReferenceLoginReachesTheHandlerWithItsPasskey(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $authentication = $ceremony['authentication'];
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
            $this->createPasskeyChallenges()->keep($authentication['options']['challenge'], ChallengePurpose::Login);
            $signInHandler = $this->createSignInHandler();

            $response = $this->createPasskeyMiddleware()->process(
                $this->createLoginRequest($authentication['options']['challenge'], $authentication['response']),
                $signInHandler
            );

            $I->assertSame(200, $response->getStatusCode(), $ceremony['algorithm']);
            $I->assertInstanceOf(PasskeyInterface::class, $signInHandler->passkey, $ceremony['algorithm']);
            $I->assertSame(ReferencePasskeys::OWNER_ID, $signInHandler->passkey->getOwnerId(), $ceremony['algorithm']);
            $I->assertSame($authentication['newCounter'], Passkey::getById($signInHandler->passkey->getId())->getCounter(), $ceremony['algorithm']);
        }
    }

    public function testChallengeServesOnce(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $authentication = $ceremony['authentication'];
        ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        $this->createPasskeyChallenges()->keep($authentication['options']['challenge'], ChallengePurpose::Login);
        $this->createPasskeyMiddleware()->process(
            $this->createLoginRequest($authentication['options']['challenge'], $authentication['response']),
            $this->createSignInHandler()
        );
        ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        $signInHandler = $this->createSignInHandler();

        $response = $this->createPasskeyMiddleware()->process(
            $this->createLoginRequest($authentication['options']['challenge'], $authentication['response']),
            $signInHandler
        );

        $I->assertSame(401, $response->getStatusCode());
        $I->assertNull($signInHandler->passkey);
        $I->assertSame($ceremony['registration']['credential']['counter'], Passkey::getById($ceremony['registration']['credential']['id'])->getCounter());
    }

    public function testUnknownChallengeIsRefused(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $authentication = $ceremony['authentication'];
        ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        $signInHandler = $this->createSignInHandler();

        $response = $this->createPasskeyMiddleware()->process(
            $this->createLoginRequest($authentication['options']['challenge'], $authentication['response']),
            $signInHandler
        );

        $I->assertSame(401, $response->getStatusCode());
        $I->assertNull($signInHandler->passkey);
    }

    public function testInactivePasskeyIsRefused(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $authentication = $ceremony['authentication'];
        $passkey = ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        $passkey->setActive(false);
        $passkey->save();
        $this->createPasskeyChallenges()->keep($authentication['options']['challenge'], ChallengePurpose::Login);
        $signInHandler = $this->createSignInHandler();

        $response = $this->createPasskeyMiddleware()->process(
            $this->createLoginRequest($authentication['options']['challenge'], $authentication['response']),
            $signInHandler
        );

        $I->assertSame(401, $response->getStatusCode());
        $I->assertNull($signInHandler->passkey);
    }

    public function testAlteredSignatureIsRefused(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $authentication = $ceremony['authentication'];
        ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        $this->createPasskeyChallenges()->keep($authentication['options']['challenge'], ChallengePurpose::Login);
        $tamperedResponse = $authentication['response'];
        $signature = $tamperedResponse['response']['signature'];
        $tamperedResponse['response']['signature'] = substr($signature, 0, -2) . strrev(substr($signature, -2));
        $signInHandler = $this->createSignInHandler();

        $response = $this->createPasskeyMiddleware()->process(
            $this->createLoginRequest($authentication['options']['challenge'], $tamperedResponse),
            $signInHandler
        );

        $I->assertNotSame($signature, $tamperedResponse['response']['signature']);
        $I->assertSame(401, $response->getStatusCode());
        $I->assertNull($signInHandler->passkey);
        $I->assertSame($ceremony['registration']['credential']['counter'], Passkey::getById($ceremony['registration']['credential']['id'])->getCounter());
    }

    public function testBodyWithoutCredentialIsRefused(UnitTester $I): void
    {
        $signInHandler = $this->createSignInHandler();
        $request = (new ServerRequestFactory())->createServerRequest('POST', ReferenceCeremonies::ORIGIN . '/auth/passkeys/token');

        $response = $this->createPasskeyMiddleware()->process($request, $signInHandler);

        $I->assertSame(401, $response->getStatusCode());
        $I->assertNull($signInHandler->passkey);
    }

    private function createPasskeyMiddleware(): PasskeyMiddleware
    {
        $webauthnConfig = new WebauthnConfig(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);

        $passkeyCeremonies = new PasskeyCeremonies(
            new Webauthn($webauthnConfig, new NullLogger()),
            $this->createPasskeyChallenges()
        );

        return new PasskeyMiddleware($passkeyCeremonies, new ResponseFactory());
    }

    private function createPasskeyChallenges(): ReferencePasskeyChallenges
    {
        $redisCache = new RedisCache(new Client([
            'scheme' => 'tcp',
            'host' => '127.0.0.1',
            'port' => 6379,
        ]));

        return new ReferencePasskeyChallenges($redisCache, new Session(), new WebauthnConfig(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN));
    }

    private function createLoginRequest(string $challenge, array $credential): ServerRequestInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', ReferenceCeremonies::ORIGIN . '/auth/passkeys/token');

        return $request->withParsedBody([
            'challenge' => $challenge,
            'credential' => $credential,
        ]);
    }

    /**
     * The sign-in handler of the application, reduced to what the tests read: the passkey it was handed.
     */
    private function createSignInHandler(): RequestHandlerInterface
    {
        return new class () implements RequestHandlerInterface {
            public ?PasskeyInterface $passkey = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->passkey = $request->getAttribute('passkey');

                return (new ResponseFactory())->createResponse(200);
            }
        };
    }
}
