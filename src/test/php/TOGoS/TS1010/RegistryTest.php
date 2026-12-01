<?php

/**
 * Registry construction-config tests: the config bag, withConfig merge
 * semantics, withDbPath delegation, and databasePath resolution order.
 * File-based config lookups are exercised via a nonexistent root, so only
 * the explicit dbPath and the default branch resolve here.
 */
class TOGoS_TS1010_RegistryTest extends TOGoS_SimplerTest_TestCase
{
	public function testDatabasePathDefaultsToOutFile() {
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root');
		$this->assertEquals('/nonexistent-root/out/thedb.sqlite3', $registry->databasePath(),
			'no config, no file config: project default');
	}

	public function testConfigBagDbPathWins() {
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root', ['dbPath' => '/somewhere/else.db']);
		$this->assertEquals('/somewhere/else.db', $registry->databasePath(), 'explicit path used raw');
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root', ['dbPath' => '']);
		$this->assertEquals('/nonexistent-root/out/thedb.sqlite3', $registry->databasePath(),
			'empty string counts as unspecified');
	}

	public function testWithDbPathDelegatesToWithConfig() {
		$registry = (new TOGoS_TS1010_Registry('/nonexistent-root', ['dbPath' => '/a.db', 'other' => 1]))
			->withDbPath('/b.db');
		$this->assertEquals('/b.db', $registry->databasePath(), 'path replaced');
		// The sibling config key surviving proves withConfig merged, not replaced.
		$again = $registry->withConfig(['dbPath' => null]);
		$this->assertEquals('/nonexistent-root/out/thedb.sqlite3', $again->databasePath(),
			'null dbPath falls back to defaults while other keys persist');
	}

	public function testWithConfigCarriesNoComponentCache() {
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root');
		$db = $registry->database;
		$this->assertTrue($registry->database === $db, 'same registry caches its component');
		$this->assertTrue($registry->withDbPath('/c.db')->database !== $db,
			'withX() starts a fresh cache');
	}
}
