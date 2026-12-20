<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

use Blackcube\Webauthn\WebauthnConfig;

/** @var array $params */

return [
    WebauthnConfig::class => [
        'class' => WebauthnConfig::class,
        '__construct()' => [
            'rpId' => $params['blackcube/webauthn']['rpId'] ?? null,
            'origin' => $params['blackcube/webauthn']['origin'] ?? null,
            'timeout' => $params['blackcube/webauthn']['timeout'] ?? 60000,
            'challengeLength' => $params['blackcube/webauthn']['challengeLength'] ?? 32,
            'challengeTtl' => $params['blackcube/webauthn']['challengeTtl'] ?? 120,
        ],
    ],
];
