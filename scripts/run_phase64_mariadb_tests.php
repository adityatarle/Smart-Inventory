<?php

/**
 * Run Phase 6.4 PHPUnit suite against MariaDB staging (not sqlite).
 * RefreshDatabase will wipe smartstock_phase64_staging — staging only.
 */

putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE=smartstock_phase64_staging');
putenv('DB_HOST=127.0.0.1');
putenv('DB_USERNAME=root');
putenv('DB_PASSWORD=');
$_ENV['DB_CONNECTION'] = 'mysql';
$_ENV['DB_DATABASE'] = 'smartstock_phase64_staging';
$_SERVER['DB_CONNECTION'] = 'mysql';
$_SERVER['DB_DATABASE'] = 'smartstock_phase64_staging';

passthru(
    PHP_BINARY.' '.escapeshellarg(__DIR__.'/../vendor/bin/phpunit')
    .' --filter Phase64AccountsReceivableTest',
    $code
);
exit($code);
