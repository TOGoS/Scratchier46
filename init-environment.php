<?php

/**
 * Initializes the PHP environment and returns the project Registry.
 * Callers use the return value:  $registry = require __DIR__.'/init-environment.php';
 *
 * TOGETL_DB, if set, selects the database file (used by tests and one-off
 * CLI work); otherwise the Registry resolves config/www.json then the
 * default out/thedb.sqlite3.
 *
 * NB: everything is wrapped in a closure because top-level `require` shares
 * the includer's variable scope — a bare `$dbPath` here once silently
 * clobbered the CLI script's own $dbPath. Keep this file side-effect-free
 * with respect to globals.
 */

return (function() {
	require_once __DIR__.'/vendor/autoload.php';
	$dbPath = getenv('TOGETL_DB');
	return new TOGoS_TS1010_Registry(__DIR__, [
		'dbPath' => $dbPath !== false && $dbPath !== '' ? $dbPath : null,
	]);
})();
