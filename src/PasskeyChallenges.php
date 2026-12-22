<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn;

use Blackcube\Webauthn\Enums\ChallengePurpose;
use Psr\SimpleCache\CacheInterface;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Session\SessionInterface;

/**
 * The challenges waiting for their ceremony. A challenge is drawn by the server, handed to the browser, and it is this
 * copy the verification compares, never the one the browser sends back. It is taken away at its first presentation,
 * honoured or not: a challenge serves once.
 *
 * They are kept in the cache of the application, which chooses where it lives (Redis, a database...). When the
 * application has no cache, the ArrayCache yiisoft/cache defines by default, which would lose them at the end of the
 * request, they are kept in the session, with their lifetime.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyChallenges
{
    protected const CACHE_KEY_PREFIX = 'webauthn_challenge_';
    protected const SESSION_KEY = 'webauthn_challenges';

    public function __construct(
        protected readonly CacheInterface $cache,
        protected readonly SessionInterface $session,
        protected readonly WebauthnConfig $webauthnConfig,
    ) {
    }

    /**
     * Draws a challenge for this purpose and keeps it for challengeTtl seconds.
     *
     * @param int|string|null $userId the owner who enrols, as the application identifies it, null for a login
     * @param string|null $userHandle the user handle given to the authenticator, base64url, null for a login
     * @return string the challenge, base64url
     */
    public function issue(
        ChallengePurpose $challengePurpose,
        int|string|null $userId = null,
        ?string $userHandle = null,
    ): string {
        $challengeBytes = random_bytes($this->webauthnConfig->getChallengeLength());
        $base64Challenge = strtr(base64_encode($challengeBytes), '+/', '-_');
        $challenge = rtrim($base64Challenge, '=');
        $this->keepChallenge($challenge, $challengePurpose, $userId, $userHandle);

        return $challenge;
    }

    /**
     * Takes a challenge away: presented once, it is worth nothing any more. Null when it is unknown, expired, or
     * issued for another purpose.
     */
    public function take(string $challenge, ChallengePurpose $challengePurpose): ?PendingChallenge
    {
        $pendingChallenge = null;
        $cacheKey = $this->buildCacheKey($challenge, $challengePurpose);
        if ($this->isCacheKept() === true) {
            $keptChallenge = $this->cache->get($cacheKey);
            if (is_array($keptChallenge) === true) {
                $this->cache->delete($cacheKey);
            }
        } else {
            $sessionChallenges = $this->session->get(static::SESSION_KEY, []);
            $keptChallenge = $sessionChallenges[$cacheKey] ?? null;
            if (is_array($keptChallenge) === true) {
                unset($sessionChallenges[$cacheKey]);
                $this->session->set(static::SESSION_KEY, $sessionChallenges);
                if ($keptChallenge['expiresAt'] < time()) {
                    $keptChallenge = null;
                }
            }
        }
        if (is_array($keptChallenge) === true) {
            $pendingChallenge = new PendingChallenge($keptChallenge['userId'], $keptChallenge['userHandle'] ?? null);
        }

        return $pendingChallenge;
    }

    /**
     * Keeps a challenge for challengeTtl seconds: in the cache, or in the session when the application has no cache.
     * The session drops the challenges whose lifetime is over at each new one.
     */
    protected function keepChallenge(
        string $challenge,
        ChallengePurpose $challengePurpose,
        int|string|null $userId,
        ?string $userHandle,
    ): void {
        $cacheKey = $this->buildCacheKey($challenge, $challengePurpose);
        $challengeTtl = $this->webauthnConfig->getChallengeTtl();
        if ($this->isCacheKept() === true) {
            $this->cache->set($cacheKey, [
                'userId' => $userId,
                'userHandle' => $userHandle,
            ], $challengeTtl);
        } else {
            $now = time();
            $sessionChallenges = $this->session->get(static::SESSION_KEY, []);
            $liveChallenges = [];
            foreach ($sessionChallenges as $sessionKey => $sessionChallenge) {
                if ($sessionChallenge['expiresAt'] >= $now) {
                    $liveChallenges[$sessionKey] = $sessionChallenge;
                }
            }
            $liveChallenges[$cacheKey] = [
                'userId' => $userId,
                'userHandle' => $userHandle,
                'expiresAt' => $now + $challengeTtl,
            ];
            $this->session->set(static::SESSION_KEY, $liveChallenges);
        }
    }

    /**
     * Whether the challenges go to the cache: not when it is the ArrayCache yiisoft/cache defines by default, which
     * forgets them at the end of the request.
     */
    protected function isCacheKept(): bool
    {
        return ($this->cache instanceof ArrayCache) === false;
    }

    /**
     * The key of a challenge: the purpose is part of it, a registration challenge is not found at a login.
     */
    protected function buildCacheKey(string $challenge, ChallengePurpose $challengePurpose): string
    {
        return static::CACHE_KEY_PREFIX . $challengePurpose->value . '_' . hash('sha256', $challenge);
    }
}
