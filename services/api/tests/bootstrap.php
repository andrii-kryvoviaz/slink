<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// @phpstan-ignore-next-line
if (method_exists(Dotenv::class, 'bootEnv')) {
    new Dotenv()->bootEnv(dirname(__DIR__).'/.env');
}

if (($token = getenv('TEST_TOKEN')) !== false) {
    $temporary = (getenv('TMPDIR') ?: '/tmp') . '/slink-test-' . $token;
    is_dir($temporary) || mkdir($temporary, 0777, true);
    putenv('TMPDIR=' . $temporary);
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
