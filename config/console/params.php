<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

use Blackcube\Webauthn\Commands\RefreshDevicesCommand;

return [
    'yiisoft/yii-console' => [
        'commands' => [
            'webauthn:refreshDevices' => RefreshDevicesCommand::class,
        ],
    ],
];
