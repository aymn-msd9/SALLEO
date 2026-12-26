<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$url = parse_url($_SERVER['DATABASE_URL'] ?? '');
if ('test' !== $_SERVER['APP_ENV']
    || '127.0.0.1' !== ($url['host'] ?? null)
    || 33306 !== ($url['port'] ?? null)
    || '/room_booking_phase6' !== ($url['path'] ?? null)
    || !empty($_SERVER['TEST_TOKEN'])
) {
    throw new RuntimeException('Les tests exigent l’instance MariaDB isolée de la phase 6.');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
