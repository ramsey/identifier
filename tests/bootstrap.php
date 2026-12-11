<?php

/**
 * Loads the functions that stand in for PHP's functions before any code of this
 * package runs, since PHP remembers which function a call found the first time
 * it ran
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/functions/Internal.php';
require __DIR__ . '/functions/Service/Dce.php';
require __DIR__ . '/functions/Service/Nic.php';
require __DIR__ . '/functions/Snowflake.php';
require __DIR__ . '/functions/Snowflake/Internal.php';
require __DIR__ . '/functions/Uuid.php';
require __DIR__ . '/functions/Uuid/Internal.php';
