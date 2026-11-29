<?php

/**
 * Bootstrap for the test runner (php vendor/bin/phpsimplertest
 * --bootstrap init-test-environment.php src/test/php). Loads the autoloader and
 * hides PHP 8 deprecations from vendor code (e.g. Nife), matching what
 * init-error-handling.php does on the web path so suite output stays clean.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require __DIR__.'/vendor/autoload.php';
