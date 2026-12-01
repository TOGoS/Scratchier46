<?php

/**
 * Initializes the PHP environment and returns the project Registry.
 * Callers use the return value:  $registry = require __DIR__.'/init-environment.php';
 */

require_once __DIR__.'/vendor/autoload.php';

return new TOGoS_TS1010_Registry(__DIR__);
