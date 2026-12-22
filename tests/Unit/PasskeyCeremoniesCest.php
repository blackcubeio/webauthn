<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use App\Models\Passkey;
use App\Services\PasskeyCeremonies;
use Blackcube\Webauthn\Enums\ChallengePurpose;
use Blackcube\Webauthn\Tests\Support\MysqlHelper;
use Blackcube\Webauthn\Tests\Support\ReferenceCeremonies;
use Blackcube\Webauthn\Tests\Support\ReferencePasskeyChallenges;
use Blackcube\Webauthn\Tests\Support\ReferencePasskeys;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\Webauthn;
use Blackcube\Webauthn\WebauthnConfig;
use Predis\Client;
use Psr\Log\NullLogger;
use Yiisoft\Session\Session;
use Yiisoft\Cache\Redis\RedisCache;
use Yiisoft\Db\Connection\ConnectionProvider;

/**
 * Tests of the sample PasskeyCeremonies on the real test base and the local Redis: the options of an enrolment, the
 * enrolment of the reference registrations, the list and the removal by owner, the options of a login, the login.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class PasskeyCeremoniesCest
{
    private const OTHER_CHALLENGE = 'b3RoZXItY2hhbGxlbmdl';

    public function _before(UnitTester $I): void
    {
        $mysqlHelper = new MysqlHelper();
        $db = $mysqlHelper->createConnection();
        ConnectionProvider::set($db);
        ReferencePasskeys::migrate($db);
        require_once dirname(__DIR__, 2) . '/samples/Services/PasskeyCeremonies.php';
    }

    public function testEnrolOptionsExcludeThePasskeysOfTheOwnerAndKeepTheChallengeForTheOwner(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        }
        $passkeyCeremonies = $this->createPasskeyCeremonies();

        $options = $passkeyCeremonies->enrolOptions(ReferencePasskeys::OWNER_ID, 'NDI', 'reference@webauthn.test', 'reference');
        $pendingChallenge = $this->createPasskeyChallenges()->take($options['challenge'], ChallengePurpose::Enrol);
        $otherOptions = $passkeyCeremonies->enrolOptions(ReferencePasskeys::OWNER_ID + 1, 'NDM', 'other', 'other');

        $I->assertCount(3, $options['excludeCredentials']);
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $credential = $ceremony['registration']['credential'];
            $I->assertContains([
                'type' => 'public-key',
                'id' => $credential['id'],
                'transports' => $credential['transports'],
            ], $options['excludeCredentials'], $ceremony['algorithm']);
        }
        $I->assertSame(ReferencePasskeys::OWNER_ID, $pendingChallenge?->getUserId());
        $I->assertSame('NDI', $pendingChallenge?->getUserHandle());
        $I->assertSame([], $otherOptions['excludeCredentials'] ?? []);
    }

    public function testReferenceRegistrationsAreEnrolledForTheirOwner(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $credential = $ceremony['registration']['credential'];
            $this->keepEnrolChallenge($ceremony, ReferencePasskeys::OWNER_ID);

            $passkey = $this->createPasskeyCeremonies()->enrol(
                ReferencePasskeys::OWNER_ID,
                $this->createEnrolmentBody($ceremony['registration']['options']['challenge'], $ceremony)
            );
            $storedPasskey = Passkey::getById($credential['id']);

            $I->assertInstanceOf(Passkey::class, $passkey, $ceremony['algorithm']);
            $I->assertSame(ReferencePasskeys::OWNER_ID, $storedPasskey?->getOwnerId(), $ceremony['algorithm']);
            $I->assertSame($ceremony['algorithm'], $storedPasskey->getName(), $ceremony['algorithm']);
            $I->assertSame($credential['credentialType'], $storedPasskey->getType(), $ceremony['algorithm']);
            $I->assertSame($credential['fmt'], $storedPasskey->getAttestationType(), $ceremony['algorithm']);
            $I->assertSame($credential['aaguid'], $storedPasskey->getAaguid(), $ceremony['algorithm']);
            $I->assertSame($credential['publicKey'], $storedPasskey->getCredentialPublicKey(), $ceremony['algorithm']);
            $I->assertSame($ceremony['registration']['options']['user']['id'], $storedPasskey->getUserHandle(), $ceremony['algorithm']);
            $I->assertSame($credential['counter'], $storedPasskey->getCounter(), $ceremony['algorithm']);
            $I->assertSame(implode(',', $credential['transports']), $storedPasskey->getTransports(), $ceremony['algorithm']);
            $I->assertTrue($storedPasskey->isActive(), $ceremony['algorithm']);
        }
    }

    public function testEnrolmentForAnotherOwnerIsRefusedAndItsChallengeServesOnce(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $enrolmentBody = $this->createEnrolmentBody($ceremony['registration']['options']['challenge'], $ceremony);
        $this->keepEnrolChallenge($ceremony, ReferencePasskeys::OWNER_ID);
        $passkeyCeremonies = $this->createPasskeyCeremonies();

        $I->assertNull($passkeyCeremonies->enrol(ReferencePasskeys::OWNER_ID + 1, $enrolmentBody));
        $I->assertNull($passkeyCeremonies->enrol(ReferencePasskeys::OWNER_ID, $enrolmentBody));
        $I->assertNull(Passkey::getById($ceremony['registration']['credential']['id']));
    }

    public function testEnrolmentWithoutIssuedChallengeOrCredentialIsRefused(UnitTester $I): void
    {
        $ceremony = ReferenceCeremonies::ES256;
        $passkeyCeremonies = $this->createPasskeyCeremonies();

        $I->assertNull($passkeyCeremonies->enrol(ReferencePasskeys::OWNER_ID, $this->createEnrolmentBody(self::OTHER_CHALLENGE, $ceremony)));
        $I->assertNull($passkeyCeremonies->enrol(ReferencePasskeys::OWNER_ID, [
            'challenge' => self::OTHER_CHALLENGE,
        ]));
        $I->assertNull(Passkey::getById($ceremony['registration']['credential']['id']));
    }

    public function testPasskeysAreListedAndRemovedByOwner(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
        }
        $credentialId = ReferenceCeremonies::ES256['registration']['credential']['id'];
        $passkeyCeremonies = $this->createPasskeyCeremonies();

        $I->assertSame(3, (int) $passkeyCeremonies->queryPasskeys(ReferencePasskeys::OWNER_ID)->count());
        $I->assertSame(0, (int) $passkeyCeremonies->queryPasskeys(ReferencePasskeys::OWNER_ID + 1)->count());
        $I->assertFalse($passkeyCeremonies->remove(ReferencePasskeys::OWNER_ID + 1, $credentialId));
        $I->assertNotNull(Passkey::getById($credentialId));
        $I->assertTrue($passkeyCeremonies->remove(ReferencePasskeys::OWNER_ID, $credentialId));
        $I->assertNull(Passkey::getById($credentialId));
        $I->assertFalse($passkeyCeremonies->remove(ReferencePasskeys::OWNER_ID, $credentialId));
        $I->assertSame(2, (int) $passkeyCeremonies->queryPasskeys(ReferencePasskeys::OWNER_ID)->count());
    }

    public function testLoginOptionsKeepTheirChallengeWithoutOwner(UnitTester $I): void
    {
        $options = $this->createPasskeyCeremonies()->loginOptions();
        $pendingChallenge = $this->createPasskeyChallenges()->take($options['challenge'], ChallengePurpose::Login);

        $I->assertSame([], $options['allowCredentials']);
        $I->assertSame(ReferenceCeremonies::RP_ID, $options['rpId']);
        $I->assertNotNull($pendingChallenge);
        $I->assertNull($pendingChallenge->getUserId());
    }

    public function testReferenceLoginsAreVerifiedTheirCounterSavedAndTheirChallengeServedOnce(UnitTester $I): void
    {
        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $authentication = $ceremony['authentication'];
            $loginBody = [
                'challenge' => $authentication['options']['challenge'],
                'credential' => $authentication['response'],
            ];
            ReferencePasskeys::store(ConnectionProvider::get(), $ceremony);
            $this->createPasskeyChallenges()->keep($authentication['options']['challenge'], ChallengePurpose::Login);
            $passkeyCeremonies = $this->createPasskeyCeremonies();

            $passkey = $passkeyCeremonies->verify($loginBody);

            $I->assertInstanceOf(Passkey::class, $passkey, $ceremony['algorithm']);
            $I->assertSame(ReferencePasskeys::OWNER_ID, $passkey->getOwnerId(), $ceremony['algorithm']);
            $I->assertSame($authentication['newCounter'], $passkey->getCounter(), $ceremony['algorithm']);
            $I->assertSame($authentication['newCounter'], Passkey::getById($ceremony['registration']['credential']['id'])?->getCounter(), $ceremony['algorithm']);
            $I->assertNull($passkeyCeremonies->verify($loginBody), $ceremony['algorithm']);
        }
    }

    private function createPasskeyCeremonies(): PasskeyCeremonies
    {
        $webauthnConfig = new WebauthnConfig(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);

        return new PasskeyCeremonies(new Webauthn($webauthnConfig, new NullLogger()), $this->createPasskeyChallenges());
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

    /**
     * Keeps the enrolment challenge of a reference ceremony for this owner, as enrolOptions() would have.
     */
    private function keepEnrolChallenge(array $ceremony, int $ownerId): void
    {
        $this->createPasskeyChallenges()->keep(
            $ceremony['registration']['options']['challenge'],
            ChallengePurpose::Enrol,
            $ownerId,
            $ceremony['registration']['options']['user']['id']
        );
    }

    private function createEnrolmentBody(string $challenge, array $ceremony): array
    {
        return [
            'challenge' => $challenge,
            'name' => $ceremony['algorithm'],
            'credential' => $ceremony['registration']['response'],
        ];
    }
}
