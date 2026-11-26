<?php

/**
 * Runs `composer run ci:check` from the project root. One fixed command for
 * people, agents and the pre-commit hook: `php scripts/ci-check.php`.
 * Uses `composer` if it is on PATH, otherwise Composer's phar in
 * %LOCALAPPDATA%\Composer\bin (the Windows installer's location).
 */
chdir(dirname(__DIR__));

$phar = getenv('LOCALAPPDATA').DIRECTORY_SEPARATOR.'Composer'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'composer.phar';
$command = is_file($phar)
    ? escapeshellarg(PHP_BINARY).' '.escapeshellarg($phar).' run ci:check'
    : 'composer run ci:check';

passthru($command, $status);
exit($status);
