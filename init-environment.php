<?php

/**
 * Initializes the PHP environment and returns the project Registry.
 * Callers use the return value:  $registry = require __DIR__.'/init-environment.php';
 *
 * This is the ONE place that consults the ambient environment (and, in the
 * future, any other un-trimmed source of truth): it reads the environment
 * variables this app actually uses, applies defaults, and hands the Registry
 * a small resolved config map keyed by env var name. Registry consumers then
 * never call getenv() and never do fallback logic — missing keys are
 * construction bugs, and requireConfig() says so loudly.
 *
 * NB: the body stays inside a closure — top-level code in an included file
 * shares the includer's variable scope, and a leaked $dbPath once silently
 * clobbered the CLI script's own variable of that name.
 */

return (function() {
	require_once __DIR__.'/vendor/autoload.php';
	$dbPath = getenv('TOGETL_DB');
	return new TOGoS_TS1010_Registry(__DIR__, [
		'TOGETL_DB' => $dbPath !== false && $dbPath !== ''
			? $dbPath
			: __DIR__.'/out/thedb.sqlite3',
	]);
})();
