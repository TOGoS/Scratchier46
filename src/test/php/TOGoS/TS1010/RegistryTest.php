<?php

/**
 * Registry construction-config tests: env-var-keyed settings, the
 * getFoo()-first magic access, requireConfig()'s loud failure, and
 * withConfig/withDbPath merge semantics.
 */
class TOGoS_TS1010_RegistryTest extends TOGoS_SimplerTest_TestCase
{
	public function testGettersPrecedeComponents() {
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root', ['TOGETL_DB' => '/somewhere/else.db']);
		$this->assertEquals('/somewhere/else.db', $registry->databasePath,
			'databasePath resolves via getDatabasePath(), not a component');
		$this->assertEquals('/somewhere/else.db', $registry->getDatabasePath(), 'method form identical');
		$this->assertTrue($registry->database->path() === '/somewhere/else.db',
			'database component built from the same config');
	}

	public function testRequireConfigThrowsWhenUnset() {
		$registry = new TOGoS_TS1010_Registry('/nonexistent-root');
		$thrown = false;
		try { $registry->databasePath; }
		catch( RuntimeException $e ) { $thrown = strpos($e->getMessage(), 'TOGETL_DB') !== false; }
		$this->assertTrue($thrown, 'missing config is a construction bug, said loudly');

		$blank = new TOGoS_TS1010_Registry('/x', ['TOGETL_DB' => '']);
		try { $blank->requireConfig('TOGETL_DB'); $this->assertTrue(false, 'empty string must also throw'); }
		catch( RuntimeException $e ) { $this->assertTrue(true, 'empty counts as unset'); }
	}

	public function testWithConfigMergesAndWithDbPathDelegates() {
		$registry = (new TOGoS_TS1010_Registry('/root', ['TOGETL_DB' => '/a.db', 'OTHER' => '1']))
			->withDbPath('/b.db');
		$this->assertEquals('/b.db', $registry->databasePath, 'withDbPath targets TOGETL_DB');
		$this->assertEquals('1', $registry->requireConfig('OTHER'), 'sibling config survives merge');

		$again = $registry->withDbPath('/c.db');
		$this->assertTrue($again->database !== $registry->database, 'fresh component cache');
	}

	public function testRootPathResolution() {
		$registry = new TOGoS_TS1010_Registry('/root/');
		$this->assertEquals('/root/out/x.db', $registry->rootPath('out/x.db'), 'relative joins root');
		$this->assertEquals('/abs/x.db', $registry->rootPath('/abs/x.db'), 'absolute passes through');
		$this->assertNull($registry->rootPath(''), 'empty is null');
	}
}
