<?php

/**
 * Router request-handling tests. These construct the router over an in-memory
 * database (via TOGETL_DB) so a fully-routed request returns 200, while routing
 * decisions themselves touch no files.
 */
class TOGoS_TS1010_RouterTest extends TOGoS_SimplerTest_TestCase
{
	private function router() {
		return new TOGoS_TS1010_Router(new TOGoS_TS1010_Registry('/nonexistent-root'));
	}

	public function testMissingParamReturnsBadRequest() {
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/subject', '', []));
		$this->assertEquals(400, $response->getStatusCode(), 'missing uri -> 400');
	}

	public function testArrayParamReturnsBadRequest() {
		// ?uri[]=x parses to an array; must 400, not 500 on the string cast.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/subject', '', ['uri' => ['x']]));
		$this->assertEquals(400, $response->getStatusCode(), 'array uri -> 400');
	}

	public function testUnknownPathReturnsNotFound() {
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/nope', '', []));
		$this->assertEquals(404, $response->getStatusCode(), 'unknown route -> 404');
	}

	public function testPathInfoComesFromRequestNotSuperglobals() {
		// A request whose own path routes to an action, even though $_SERVER
		// (unset here) says otherwise; unknown routes prove routing used the arg.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/import', '', [])); // missing param -> 400
		$this->assertEquals(400, $response->getStatusCode(), 'routed by request path');
	}

	public function testQueryParamsCannotReachViewScope() {
		// Request input (query) and presentation params (PageUtil scope) are
		// separate channels: only PageAction::$viewSettingParams crosses over.
		$db = sys_get_temp_dir().'/ts1010-router-'.getmypid().'.sqlite3';
		@unlink($db);
		$setup = new PDO('sqlite:'.$db);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($setup);
		unset($setup);
		$registry = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $db]);
		$response = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/parts', '', [
			'basePath' => '//evil.example/app',	// now purely a config name; query cannot set it
			'PU' => 'hijack',					// must never override the framework handle
			'imports' => 'clobber',				// view var; must be ignored
		]));
		@unlink($db);
		$this->assertEquals(200, $response->getStatusCode(), 'page renders despite hostile params');
		$body = (string)$response->getContent();
		$this->assertTrue(strpos($body, '//evil.example') === false, 'hostile basePath neutralized');
		$this->assertTrue(strpos($body, './base.css') !== false, 'links fall back to dot-relative');
	}
}
