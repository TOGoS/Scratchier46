<?php

/**
 * Skeleton smoke test: proves the composer autoload maps, the sidecar test
 * directories, and the dependency choices all actually work before any
 * project design is committed to.
 */
class S46_C15005_Common_SmokeTest extends TOGoS_SimplerTest_TestCase
{
	public function testDepsLoadable() {
		$this->assertTrue(class_exists('EarthIT_JSON'), 'earthit/php-common present (JSON conventions)');
		$this->assertTrue(class_exists('EarthIT_JSON_PrettyPrintedJSONBlob'), 'pretty JSON blob present');
		$this->assertTrue(interface_exists('Nife_Blob'), 'nife present (push-sink writeTo protocol)');
	}

	public function testPhpFloor() {
		$this->assertTrue(version_compare(PHP_VERSION, '7.4', '>='), 'PHP meets composer floor');
	}
}
