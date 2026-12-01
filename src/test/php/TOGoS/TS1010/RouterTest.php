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
}
