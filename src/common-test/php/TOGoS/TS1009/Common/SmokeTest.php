<?php

/**
 * Skeleton smoke test: proves the composer autoload maps, the sidecar test
 * directories, and the dependency choices all actually work; plus a
 * deprecation canary so first-party dynamic-property-class bugs can't hide
 * behind the bootstrap's vendor-focused E_DEPRECATED mask.
 */
class TOGoS_TS1009_Common_SmokeTest extends TOGoS_SimplerTest_TestCase
{
	public function testDepsLoadable() {
		$this->assertTrue( class_exists( 'EarthIT_JSON' ), 'earthit/php-common present (JSON conventions)' );
		$this->assertTrue( class_exists( 'EarthIT_JSON_PrettyPrintedJSONBlob' ), 'pretty JSON blob present' );
		$this->assertTrue( interface_exists( 'Nife_Blob' ), 'nife present (push-sink writeTo protocol)' );
	}

	public function testPhpFloor() {
		$this->assertTrue( version_compare( PHP_VERSION, '7.4', '>=' ), 'PHP meets composer floor' );
	}

	public function testDeprecationCanary() {
		$seen = [];
		set_error_handler( function ( $no, $msg ) use ( &$seen ) {
			if( $no === E_DEPRECATED ) $seen[] = $msg;
			return true;
		}, E_ALL );
		try {
			$out = [];
			$splitter = new TOGoS_TS1009_Common_LineSplitter( 'c.org',
				function ( $token ) use ( &$out ) {
					if( $token !== null ) $out[] = $token['text'];
				} );
			$splitter( "ab\ncd" );
			$splitter( null );
		} finally {
			restore_error_handler();
		}
		$this->assertSame( [ 'ab', 'cd' ], $out, 'pipeline actually ran' );
		$this->assertSame( [], $seen, 'no first-party deprecations from the core pipeline' );
	}
}
