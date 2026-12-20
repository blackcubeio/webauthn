<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Webauthn\Tests\Unit;

use Blackcube\Webauthn\Tests\Support\ReferenceCeremonies;
use Blackcube\Webauthn\Tests\Support\UnitTester;
use Blackcube\Webauthn\Webauthn;
use Blackcube\Webauthn\WebauthnConfig;
use Psr\Log\NullLogger;
use Webauthn\CredentialRecord;

/**
 * Tests of the two ceremonies against the reference ceremonies: what @simplewebauthn/server accepted is accepted,
 * what it refused is refused, and a key enrolled by it logs in here. The options follow the reference but for the
 * relying party name, which carries the relying party identifier (web-auth/webauthn-lib 5.3 deprecates the name).
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class WebauthnCest
{
    public function testReferenceRegistrationsAreVerified(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);

        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $registration = $ceremony['registration'];
            $credentialRecord = $this->verifyRegistration($webauthn, $registration['response'], $registration['options']['challenge'], $registration['options']);

            $I->assertInstanceOf(CredentialRecord::class, $credentialRecord, $ceremony['algorithm']);
            $I->assertSame($registration['credential']['id'], $this->encode($credentialRecord->publicKeyCredentialId), $ceremony['algorithm']);
            $I->assertSame($registration['credential']['publicKey'], $this->encode($credentialRecord->credentialPublicKey), $ceremony['algorithm']);
            $I->assertSame(ReferenceCeremonies::USER_ID, $credentialRecord->userHandle, $ceremony['algorithm']);
            $I->assertSame($registration['credential']['counter'], $credentialRecord->counter, $ceremony['algorithm']);
            $I->assertSame($registration['credential']['aaguid'], $credentialRecord->aaguid->toRfc4122(), $ceremony['algorithm']);
            $I->assertSame($registration['credential']['transports'], $credentialRecord->transports, $ceremony['algorithm']);
        }
    }

    public function testReferenceLoginsAreVerifiedWithTheStoredKey(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);

        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $authentication = $ceremony['authentication'];
            $credentialRecord = $this->createStoredRecord($webauthn, $ceremony, $ceremony['registration']['credential']['counter']);

            $checkedCredentialRecord = $webauthn->verifyAuthentication(
                $authentication['response'],
                $authentication['options']['challenge'],
                $credentialRecord
            );

            $I->assertInstanceOf(CredentialRecord::class, $checkedCredentialRecord, $ceremony['algorithm']);
            $I->assertSame($authentication['newCounter'], $checkedCredentialRecord->counter, $ceremony['algorithm']);
        }
    }

    public function testRegistrationRefusedByTheReferenceIsRefused(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);
        $otherOriginWebauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, 'https://other.test');
        $otherRpIdWebauthn = $this->createWebauthn('other.test', ReferenceCeremonies::ORIGIN);
        $otherChallenge = $this->encode('other-challenge');

        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $registration = $ceremony['registration'];
            $challenge = $registration['options']['challenge'];
            $refusedCases = [
                'otherChallenge' => $this->verifyRegistration($webauthn, $registration['response'], $otherChallenge, $registration['options']),
                'otherOrigin' => $this->verifyRegistration($otherOriginWebauthn, $registration['response'], $challenge, $registration['options']),
                'otherRpId' => $this->verifyRegistration($otherRpIdWebauthn, $registration['response'], $challenge, $registration['options']),
            ];

            foreach ($refusedCases as $caseName => $credentialRecord) {
                $I->assertNotNull($registration['refusals'][$caseName], $ceremony['algorithm'] . ' ' . $caseName . ' refused by the reference');
                $I->assertNull($credentialRecord, $ceremony['algorithm'] . ' ' . $caseName);
            }
        }
    }

    public function testLoginRefusedByTheReferenceIsRefused(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);
        $otherOriginWebauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, 'https://other.test');
        $otherChallenge = $this->encode('other-challenge');

        foreach (ReferenceCeremonies::ALL as $ceremony) {
            $authentication = $ceremony['authentication'];
            $challenge = $authentication['options']['challenge'];
            $credentialRecord = $this->createStoredRecord($webauthn, $ceremony, $ceremony['registration']['credential']['counter']);
            $counterSeenRecord = $this->createStoredRecord($webauthn, $ceremony, $authentication['newCounter']);
            $tamperedResponse = $authentication['response'];
            $tamperedResponse['response']['signature'] = $this->alterLastByte($tamperedResponse['response']['signature']);
            $refusedCases = [
                'otherChallenge' => $webauthn->verifyAuthentication($authentication['response'], $otherChallenge, $credentialRecord),
                'otherOrigin' => $otherOriginWebauthn->verifyAuthentication($authentication['response'], $challenge, $credentialRecord),
                'alteredSignature' => $webauthn->verifyAuthentication($tamperedResponse, $challenge, $credentialRecord),
                'counterAlreadySeen' => $webauthn->verifyAuthentication($authentication['response'], $challenge, $counterSeenRecord),
            ];

            foreach ($refusedCases as $caseName => $checkedCredentialRecord) {
                $I->assertNotNull($authentication['refusals'][$caseName], $ceremony['algorithm'] . ' ' . $caseName . ' refused by the reference');
                $I->assertNull($checkedCredentialRecord, $ceremony['algorithm'] . ' ' . $caseName);
            }
        }
    }

    public function testCredentialOfTheOtherCeremonyIsRefused(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);
        $ceremony = ReferenceCeremonies::ES256;
        $credentialRecord = $this->createStoredRecord($webauthn, $ceremony, $ceremony['registration']['credential']['counter']);

        $I->assertNull($this->verifyRegistration(
            $webauthn,
            $ceremony['authentication']['response'],
            $ceremony['registration']['options']['challenge'],
            $ceremony['registration']['options']
        ));
        $I->assertNull($webauthn->verifyAuthentication(
            $ceremony['registration']['response'],
            $ceremony['authentication']['options']['challenge'],
            $credentialRecord
        ));
    }

    public function testCreationOptionsCarryTheContract(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);
        $referenceOptions = ReferenceCeremonies::ES256['registration']['options'];
        $enrolledCredential = ReferenceCeremonies::RS256['registration']['credential'];

        $creationOptions = $webauthn->getCreationOptions(
            $referenceOptions['challenge'],
            $referenceOptions['user']['id'],
            $referenceOptions['user']['name'],
            $referenceOptions['user']['displayName'],
            [
                [
                    'id' => $enrolledCredential['id'],
                    'transports' => $enrolledCredential['transports'],
                ],
            ]
        );

        $I->assertSame($referenceOptions['challenge'], $creationOptions['challenge']);
        $I->assertSame($referenceOptions['rp']['id'], $creationOptions['rp']['id']);
        $I->assertSame(ReferenceCeremonies::RP_ID, $creationOptions['rp']['name']);
        $I->assertSame($referenceOptions['extensions'], $creationOptions['extensions']);
        $I->assertSame($referenceOptions['user'], $creationOptions['user']);
        $I->assertSame($referenceOptions['timeout'], $creationOptions['timeout']);
        $I->assertSame($referenceOptions['attestation'], $creationOptions['attestation']);
        $I->assertSame($referenceOptions['authenticatorSelection'], [
            'residentKey' => $creationOptions['authenticatorSelection']['residentKey'],
            'userVerification' => $creationOptions['authenticatorSelection']['userVerification'],
            'requireResidentKey' => $creationOptions['authenticatorSelection']['requireResidentKey'],
        ]);
        $I->assertSame([
            [
                'type' => 'public-key',
                'alg' => -8,
            ],
            [
                'type' => 'public-key',
                'alg' => -7,
            ],
            [
                'type' => 'public-key',
                'alg' => -257,
            ],
        ], $creationOptions['pubKeyCredParams']);
        $I->assertSame([
            [
                'type' => 'public-key',
                'id' => $enrolledCredential['id'],
                'transports' => $enrolledCredential['transports'],
            ],
        ], $creationOptions['excludeCredentials']);
    }

    public function testRequestOptionsAnnounceNoKey(UnitTester $I): void
    {
        $webauthn = $this->createWebauthn(ReferenceCeremonies::RP_ID, ReferenceCeremonies::ORIGIN);
        $referenceOptions = ReferenceCeremonies::ES256['authentication']['options'];

        $requestOptions = $webauthn->getRequestOptions($referenceOptions['challenge']);

        $I->assertSame($referenceOptions['challenge'], $requestOptions['challenge']);
        $I->assertSame($referenceOptions['rpId'], $requestOptions['rpId']);
        $I->assertSame($referenceOptions['timeout'], $requestOptions['timeout']);
        $I->assertSame($referenceOptions['userVerification'], $requestOptions['userVerification']);
        $I->assertSame([], $requestOptions['allowCredentials']);
    }

    private function createWebauthn(string $rpId, string $origin): Webauthn
    {
        return new Webauthn(new WebauthnConfig($rpId, $origin), new NullLogger());
    }

    private function verifyRegistration(Webauthn $webauthn, array $response, string $challenge, array $referenceOptions): ?CredentialRecord
    {
        return $webauthn->verifyRegistration(
            $response,
            $challenge,
            $referenceOptions['user']['id'],
            $referenceOptions['user']['name'],
            $referenceOptions['user']['displayName']
        );
    }

    /**
     * The key as the reference library stored it: the columns of the JSON contract, in base64url.
     */
    private function createStoredRecord(Webauthn $webauthn, array $ceremony, int $counter): CredentialRecord
    {
        $credential = $ceremony['registration']['credential'];

        return $webauthn->createCredentialRecord(
            $credential['id'],
            $credential['publicKey'],
            $ceremony['registration']['options']['user']['id'],
            $counter,
            $credential['transports'],
            $credential['aaguid']
        );
    }

    private function alterLastByte(string $encoded): string
    {
        $bytes = base64_decode(strtr($encoded, '-_', '+/'), false);
        $lastByte = ord($bytes[strlen($bytes) - 1]) ^ 0xff;
        $alteredBytes = substr($bytes, 0, -1) . chr($lastByte);

        return $this->encode($alteredBytes);
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
