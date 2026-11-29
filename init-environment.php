<?php

/**
 * Initializes the PHP environment and returns the project Registry.
 * Callers use the return value:  $registry = require __DIR__.'/init-environment.php';
 */

require_once __DIR__.'/vendor/autoload.php';

return new S46_C15004_Registry(__DIR__);
