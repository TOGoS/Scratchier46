<?php

/**
 * Bootstrap for the test runner. Loads the autoloader and hides PHP 8
 * deprecations from vendor code (e.g. Nife/EarthIT), matching what
 * init-error-handling will do on application paths so suite output stays
 * clean.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require __DIR__.'/vendor/autoload.php';
