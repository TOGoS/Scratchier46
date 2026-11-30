<?php

/**
 * Test-only helpers shared across module suites. Not named *Test, so the
 * simpler-test finder ignores it while autoload-dev still resolves it.
 */
class TOGoS_TS1009_Common_TestSupport
{
	/** Deep copy of a node tree with all sourceLocation keys removed. */
	public static function stripLocations( $node ) {
		if( !is_array( $node ) ) return $node;
		$out = [];
		foreach( $node as $k => $v ) {
			if( $k === 'sourceLocation' ) continue;
			$out[$k] = is_array( $v ) ? self::stripLocations( $v ) : $v;
		}
		return $out;
	}

	private function __construct() {} // static-only
}
