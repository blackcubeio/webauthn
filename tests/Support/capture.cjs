/**
 * Captures the reference ceremonies of this package and writes them to ReferenceCeremonies.php, next to this file.
 *
 * The virtual authenticator of Chromium (DevTools WebAuthn domain, driven by Playwright) plays real ceremonies on
 * https://webauthn.test: for each algorithm, a registration then a login with the discoverable key. Options are
 * generated and responses verified by @simplewebauthn/server, with the settings of the a-team core (attestation
 * none, resident key and user verification required). The alterations the library refuses are kept with its message.
 *
 * Run with both modules on the path:
 * NODE_PATH=<node_modules with playwright>:<node_modules with @simplewebauthn/server> node tests/Support/capture.cjs
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
const { readFileSync, writeFileSync } = require('node:fs');
const { dirname, join } = require('node:path');
const { chromium } = require('playwright');
const {
    generateAuthenticationOptions,
    generateRegistrationOptions,
    verifyAuthenticationResponse,
    verifyRegistrationResponse,
} = require('@simplewebauthn/server');

const RP_ID = 'webauthn.test';
const RP_NAME = 'Webauthn reference';
const ORIGIN = 'https://webauthn.test';
const OTHER_ORIGIN = 'https://other.test';
const OTHER_RP_ID = 'other.test';
const OTHER_CHALLENGE = Buffer.from('other-challenge').toString('base64url');
const USER_ID = '42';
const USER_NAME = 'reference@webauthn.test';
const TIMEOUT = 60000;
const ALGORITHMS = [
    { name: 'ES256', id: -7 },
    { name: 'RS256', id: -257 },
    { name: 'EdDSA', id: -8 },
];
// The library does not export its package.json: it is read next to the resolved entry point (script/index.js).
const LIBRARY_VERSION = JSON.parse(
    readFileSync(join(dirname(require.resolve('@simplewebauthn/server')), '..', 'package.json'), 'utf8'),
).version;

/** The message the library refuses with, or null when it accepts. */
async function refusalOf(verify) {
    let refusal = null;

    try {
        const verification = await verify();

        if (verification.verified === false) {
            refusal = 'verified: false';
        }
    } catch (error) {
        refusal = error instanceof Error ? error.message : String(error);
    }

    return refusal;
}

/** The signature with its last byte inverted, in base64url. */
function alteredSignature(signature) {
    const bytes = Buffer.from(signature, 'base64url');

    bytes[bytes.length - 1] = bytes[bytes.length - 1] ^ 0xff;

    return bytes.toString('base64url');
}

async function registrationOf(page, algorithm) {
    const options = await generateRegistrationOptions({
        rpName: RP_NAME,
        rpID: RP_ID,
        userID: Uint8Array.from(Buffer.from(USER_ID)),
        userName: USER_NAME,
        userDisplayName: USER_NAME.split('@')[0],
        timeout: TIMEOUT,
        attestationType: 'none',
        excludeCredentials: [],
        authenticatorSelection: {
            residentKey: 'required',
            userVerification: 'required',
        },
        supportedAlgorithmIDs: [algorithm.id],
    });
    const response = await page.evaluate(async (optionsJson) => {
        const credential = await navigator.credentials.create({
            publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(optionsJson),
        });

        return credential.toJSON();
    }, options);
    const verification = await verifyRegistrationResponse({
        response,
        expectedChallenge: options.challenge,
        expectedOrigin: ORIGIN,
        expectedRPID: RP_ID,
    });
    const info = verification.registrationInfo;

    return {
        options,
        response,
        verified: verification.verified,
        credential: {
            id: info.credential.id,
            publicKey: Buffer.from(info.credential.publicKey).toString('base64url'),
            counter: info.credential.counter,
            transports: info.credential.transports ?? [],
            aaguid: info.aaguid,
            fmt: info.fmt,
            credentialType: info.credentialType,
            userVerified: info.userVerified,
        },
        refusals: {
            otherChallenge: await refusalOf(() => verifyRegistrationResponse({
                response,
                expectedChallenge: OTHER_CHALLENGE,
                expectedOrigin: ORIGIN,
                expectedRPID: RP_ID,
            })),
            otherOrigin: await refusalOf(() => verifyRegistrationResponse({
                response,
                expectedChallenge: options.challenge,
                expectedOrigin: OTHER_ORIGIN,
                expectedRPID: RP_ID,
            })),
            otherRpId: await refusalOf(() => verifyRegistrationResponse({
                response,
                expectedChallenge: options.challenge,
                expectedOrigin: ORIGIN,
                expectedRPID: OTHER_RP_ID,
            })),
        },
    };
}

async function authenticationOf(page, registration) {
    const credential = {
        id: registration.credential.id,
        publicKey: Uint8Array.from(Buffer.from(registration.credential.publicKey, 'base64url')),
        counter: registration.credential.counter,
        transports: registration.credential.transports,
    };
    const options = await generateAuthenticationOptions({
        rpID: RP_ID,
        timeout: TIMEOUT,
        userVerification: 'required',
    });
    const response = await page.evaluate(async (optionsJson) => {
        const assertion = await navigator.credentials.get({
            publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(optionsJson),
        });

        return assertion.toJSON();
    }, options);
    const verification = await verifyAuthenticationResponse({
        response,
        expectedChallenge: options.challenge,
        expectedOrigin: ORIGIN,
        expectedRPID: RP_ID,
        credential,
    });
    const tamperedResponse = {
        ...response,
        response: {
            ...response.response,
            signature: alteredSignature(response.response.signature),
        },
    };

    return {
        options,
        response,
        verified: verification.verified,
        newCounter: verification.authenticationInfo.newCounter,
        userVerified: verification.authenticationInfo.userVerified,
        refusals: {
            otherChallenge: await refusalOf(() => verifyAuthenticationResponse({
                response,
                expectedChallenge: OTHER_CHALLENGE,
                expectedOrigin: ORIGIN,
                expectedRPID: RP_ID,
                credential,
            })),
            otherOrigin: await refusalOf(() => verifyAuthenticationResponse({
                response,
                expectedChallenge: options.challenge,
                expectedOrigin: OTHER_ORIGIN,
                expectedRPID: RP_ID,
                credential,
            })),
            alteredSignature: await refusalOf(() => verifyAuthenticationResponse({
                response: tamperedResponse,
                expectedChallenge: options.challenge,
                expectedOrigin: ORIGIN,
                expectedRPID: RP_ID,
                credential,
            })),
            counterAlreadySeen: await refusalOf(() => verifyAuthenticationResponse({
                response,
                expectedChallenge: options.challenge,
                expectedOrigin: ORIGIN,
                expectedRPID: RP_ID,
                credential: { ...credential, counter: verification.authenticationInfo.newCounter },
            })),
        },
    };
}

/** A JavaScript value written as a PHP literal: short arrays, one element per line, trailing comma. */
function phpLiteral(value, depth) {
    const padding = '    '.repeat(depth);
    let literal = '';

    if (value === null || value === undefined) {
        literal = 'null';
    } else if (typeof value === 'boolean') {
        literal = value === true ? 'true' : 'false';
    } else if (typeof value === 'number') {
        literal = String(value);
    } else if (typeof value === 'string') {
        literal = '\'' + value.replace(/\\/g, '\\\\').replace(/'/g, '\\\'') + '\'';
    } else if (Array.isArray(value) === true) {
        literal = value.length === 0
            ? '[]'
            : '[\n' + value.map((element) => padding + '    ' + phpLiteral(element, depth + 1) + ',').join('\n') + '\n' + padding + ']';
    } else {
        const keys = Object.keys(value);

        literal = keys.length === 0
            ? '[]'
            : '[\n' + keys.map((key) => padding + '    ' + phpLiteral(key, depth + 1) + ' => ' + phpLiteral(value[key], depth + 1) + ',').join('\n') + '\n' + padding + ']';
    }

    return literal;
}

function referenceClassOf(capturedAt, browserVersion, ceremonies) {
    const constants = ceremonies.map((ceremony) => '    public const ' + ceremony.algorithm.toUpperCase() + ' = ' + phpLiteral(ceremony, 1) + ';');
    const all = ceremonies.map((ceremony) => '        self::' + ceremony.algorithm.toUpperCase() + ',');

    return [
        '<?php',
        '',
        'declare(strict_types=1);',
        '',
        '/**',
        ' * @copyright 2010-2027 Blackcube - Philippe Gaultier',
        ' * @license https://www.blackcube.io/license',
        ' * @link https://www.blackcube.io',
        ' */',
        '',
        'namespace Blackcube\\Webauthn\\Tests\\Support;',
        '',
        '/**',
        ' * Ceremonies played on ' + capturedAt + ' by the virtual authenticator of Chromium ' + browserVersion + ' (DevTools',
        ' * WebAuthn domain), with options generated and responses verified by @simplewebauthn/server ' + LIBRARY_VERSION + ': for',
        ' * each algorithm, a registration then a login with the discoverable key, both verified, and the alterations the',
        ' * library refused, with its message. They are the contract this package has to keep. Written by',
        ' * tests/Support/capture.cjs.',
        ' *',
        ' * @copyright 2010-2027 Blackcube - Philippe Gaultier',
        ' * @license https://www.blackcube.io/license',
        ' * @link https://www.blackcube.io',
        ' */',
        'class ReferenceCeremonies',
        '{',
        '    public const RP_ID = ' + phpLiteral(RP_ID, 1) + ';',
        '',
        '    public const ORIGIN = ' + phpLiteral(ORIGIN, 1) + ';',
        '',
        '    public const USER_ID = ' + phpLiteral(USER_ID, 1) + ';',
        '',
        constants.join('\n\n'),
        '',
        '    public const ALL = [',
        all.join('\n'),
        '    ];',
        '}',
        '',
    ].join('\n');
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    const page = await browser.newPage();
    const ceremonies = [];

    await page.route(ORIGIN + '/**', (route) => route.fulfill({
        status: 200,
        contentType: 'text/html',
        body: '<!DOCTYPE html><html><body>reference</body></html>',
    }));
    await page.goto(ORIGIN + '/');

    const cdp = await page.context().newCDPSession(page);

    await cdp.send('WebAuthn.enable');

    for (const algorithm of ALGORITHMS) {
        const { authenticatorId } = await cdp.send('WebAuthn.addVirtualAuthenticator', {
            options: {
                protocol: 'ctap2',
                transport: 'internal',
                hasResidentKey: true,
                hasUserVerification: true,
                isUserVerified: true,
            },
        });
        const registration = await registrationOf(page, algorithm);
        const authentication = await authenticationOf(page, registration);

        await cdp.send('WebAuthn.removeVirtualAuthenticator', { authenticatorId });
        ceremonies.push({
            algorithm: algorithm.name,
            algorithmId: algorithm.id,
            registration,
            authentication,
        });
        console.log(JSON.stringify({
            algorithm: algorithm.name,
            registered: registration.verified,
            authenticated: authentication.verified,
            registrationRefusals: registration.refusals,
            authenticationRefusals: authentication.refusals,
        }));
    }

    writeFileSync(
        join(__dirname, 'ReferenceCeremonies.php'),
        referenceClassOf(new Date().toISOString().slice(0, 10), browser.version(), ceremonies),
    );
    await browser.close();
})().catch((error) => {
    console.error('FAILED ' + (error instanceof Error ? error.message : String(error)));
    process.exit(1);
});
