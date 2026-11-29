<?php

/**
 * Initializes the PHP environment and returns the project Registry.
 *
 * - Loads the Composer autoloader.
 * - Defines a few global helper functions used by views.
 * - Registers a PSR-4-friendly fallback for the underscore namespace.
 * - Constructs the Registry and returns it (also stored in a global so
 *   harnesses that don't consume the return value, e.g. tests, can find it).
 *
 * Usage:  $registry = require __DIR__.'/init-environment.php';
 */

require_once __DIR__.'/vendor/autoload.php';

if( !defined('S46_C15004_ROOT_DIR') ) {
	define('S46_C15004_ROOT_DIR', __DIR__);
}

if( !function_exists('eht') ) {
	/** Echo HTML-escaped text. */
	function eht( $text ) {
		echo htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if( !function_exists('coalesce') ) {
	/** Return $v if set and not null, else $default. */
	function coalesce( $v, $default = null ) {
		return (isset($v) && $v !== null) ? $v : $default;
	}
}

global $S46_C15004_Registry;
$S46_C15004_Registry = new S46_C15004_Registry(S46_C15004_ROOT_DIR);
return $S46_C15004_Registry;
