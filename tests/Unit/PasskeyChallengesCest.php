<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\PasskeyChallenges;
use Blackcube\Webauthn\PendingChallenge;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\WebauthnConfig;
use Predis\Client;
use Yiisoft\Cache\Cache;
use Yiisoft\Cache\Redis\RedisCache;

/**
 * Tests of the challenges kept in a RedisCache on the local Redis: each test builds its own PasskeyChallenges, as two
 * requests would, so a challenge is only found if the cache outlives the instance that issued it.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyChallengesCest
{
    public function testChallengeServesOnceForItsUser(UnitTester $I): void
    {
        $challenge = $this->createPasskeyChallenges(120)->issue(ChallengePurpose::Enrol, 42);
        $pendingChallenge = $this->createPasskeyChallenges(120)->take($challenge, ChallengePurpose::Enrol);

        $I->assertSame(43, strlen($challenge));
        $I->assertInstanceOf(PendingChallenge::class, $pendingChallenge);
        $I->assertSame(42, $pendingChallenge->getUserId());
        $I->assertNull($this->createPasskeyChallenges(120)->take($challenge, ChallengePurpose::Enrol));
    }

    public function testLoginChallengeHasNoUser(UnitTester $I): void
    {
        $challenge = $this->createPasskeyChallenges(120)->issue(ChallengePurpose::Login);
        $pendingChallenge = $this->createPasskeyChallenges(120)->take($challenge, ChallengePurpose::Login);

        $I->assertInstanceOf(PendingChallenge::class, $pendingChallenge);
        $I->assertNull($pendingChallenge->getUserId());
    }

    public function testChallengeIsBoundToItsPurpose(UnitTester $I): void
    {
        $challenge = $this->createPasskeyChallenges(120)->issue(ChallengePurpose::Login);

        $I->assertNull($this->createPasskeyChallenges(120)->take($challenge, ChallengePurpose::Enrol));
        $I->assertInstanceOf(PendingChallenge::class, $this->createPasskeyChallenges(120)->take($challenge, ChallengePurpose::Login));
    }

    public function testExpiredChallengeIsRefused(UnitTester $I): void
    {
        $challenge = $this->createPasskeyChallenges(1)->issue(ChallengePurpose::Login);
        sleep(2);

        $I->assertNull($this->createPasskeyChallenges(1)->take($challenge, ChallengePurpose::Login));
    }

    public function testUnknownChallengeIsRefused(UnitTester $I): void
    {
        $I->assertNull($this->createPasskeyChallenges(120)->take('unknown-challenge', ChallengePurpose::Login));
    }

    public function testChallengesAreDrawnAtRandom(UnitTester $I): void
    {
        $passkeyChallenges = $this->createPasskeyChallenges(120);

        $firstChallenge = $passkeyChallenges->issue(ChallengePurpose::Login);
        $secondChallenge = $passkeyChallenges->issue(ChallengePurpose::Login);

        $I->assertNotSame($firstChallenge, $secondChallenge);
    }

    private function createPasskeyChallenges(int $challengeTtl): PasskeyChallenges
    {
        $redisCache = new RedisCache(new Client([
            'scheme' => 'tcp',
            'host' => '127.0.0.1',
            'port' => 6379,
        ]));
        $webauthnConfig = new WebauthnConfig('webauthn.test', 'https://webauthn.test', 60000, 32, $challengeTtl);

        return new PasskeyChallenges(new Cache($redisCache), $webauthnConfig);
    }
}
