<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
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
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Session\Session;
use Yiisoft\Cache\Redis\RedisCache;

/**
 * Tests of the challenges kept in a RedisCache on the local Redis: each test builds its own PasskeyChallenges, as two
 * requests would, so a challenge is only found if the cache outlives the instance that issued it. Without a cache (the
 * ArrayCache of yiisoft/cache, a new one for each step), the challenges are kept in the session the steps share.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyChallengesCest
{
    private static ?Session $session = null;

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

    public function testWithoutCacheChallengeServesOnceFromTheSession(UnitTester $I): void
    {
        $session = $this->createSession();
        $challenge = $this->createSessionPasskeyChallenges($session, 120)->issue(ChallengePurpose::Enrol, 42, 'NDI');
        $pendingChallenge = $this->createSessionPasskeyChallenges($session, 120)->take($challenge, ChallengePurpose::Enrol);

        $I->assertInstanceOf(PendingChallenge::class, $pendingChallenge);
        $I->assertSame(42, $pendingChallenge->getUserId());
        $I->assertSame('NDI', $pendingChallenge->getUserHandle());
        $I->assertNull($this->createSessionPasskeyChallenges($session, 120)->take($challenge, ChallengePurpose::Enrol));
        $I->assertSame([], $session->get('webauthn_challenges'));
    }

    public function testWithoutCacheChallengeIsBoundToItsPurpose(UnitTester $I): void
    {
        $session = $this->createSession();
        $challenge = $this->createSessionPasskeyChallenges($session, 120)->issue(ChallengePurpose::Login);

        $I->assertNull($this->createSessionPasskeyChallenges($session, 120)->take($challenge, ChallengePurpose::Enrol));
        $I->assertInstanceOf(PendingChallenge::class, $this->createSessionPasskeyChallenges($session, 120)->take($challenge, ChallengePurpose::Login));
    }

    public function testWithoutCacheExpiredChallengeIsRefused(UnitTester $I): void
    {
        $session = $this->createSession();
        $challenge = $this->createSessionPasskeyChallenges($session, 1)->issue(ChallengePurpose::Login);
        sleep(2);

        $I->assertNull($this->createSessionPasskeyChallenges($session, 1)->take($challenge, ChallengePurpose::Login));
    }

    public function testWithoutCacheExpiredChallengesLeaveTheSession(UnitTester $I): void
    {
        $session = $this->createSession();
        $this->createSessionPasskeyChallenges($session, 1)->issue(ChallengePurpose::Login);
        $this->createSessionPasskeyChallenges($session, 1)->issue(ChallengePurpose::Login);
        sleep(2);
        $liveChallenge = $this->createSessionPasskeyChallenges($session, 120)->issue(ChallengePurpose::Login);

        $I->assertCount(1, $session->get('webauthn_challenges'));
        $I->assertInstanceOf(PendingChallenge::class, $this->createSessionPasskeyChallenges($session, 120)->take($liveChallenge, ChallengePurpose::Login));
    }

    /**
     * One Session for the whole run: PHP has one native session per process, a second Session object would find it
     * already open and never learn its id.
     */
    private function createSession(): Session
    {
        if (self::$session === null) {
            self::$session = new Session();
        }
        self::$session->set('webauthn_challenges', []);

        return self::$session;
    }

    private function createSessionPasskeyChallenges(Session $session, int $challengeTtl): PasskeyChallenges
    {
        $webauthnConfig = new WebauthnConfig('webauthn.test', 'https://webauthn.test', 60000, 32, $challengeTtl);

        return new PasskeyChallenges(new ArrayCache(), $session, $webauthnConfig);
    }

    private function createPasskeyChallenges(int $challengeTtl): PasskeyChallenges
    {
        $redisCache = new RedisCache(new Client([
            'scheme' => 'tcp',
            'host' => '127.0.0.1',
            'port' => 6379,
        ]));
        $webauthnConfig = new WebauthnConfig('webauthn.test', 'https://webauthn.test', 60000, 32, $challengeTtl);

        return new PasskeyChallenges($redisCache, new Session(), $webauthnConfig);
    }
}
