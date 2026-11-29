<?php

/**
 * Maps a Nife request to a page action and runs it, returning a
 * Nife_HTTP_Response. This is the single request-handling entry point, so it
 * can be driven by www/bootstrap.php (php -S / Apache) or called directly with
 * a Nife request from another site.
 */
class S46_C15004_Router extends S46_C15004_Component
{
	/** @return Nife_HTTP_Response */
	public function handleRequest( Nife_HTTP_Request $request ) {
		$path = $this->pathInfo($request);
		$params = $this->queryParams($request);
		// Let the built-in server serve real static files out of www/.
		if( $this->isStaticAsset($path) ) return null;
		$action = $this->requestToAction($request, $path, $params);
		if( $action === null ) {
			return Nife_Util::httpResponse(404, "Not found: {$path}", 'text/plain; charset=utf-8');
		}
		return $action();
	}

	/**
	 * @param string $path  path info, e.g. '/subject'
	 * @param array  $params query parameters
	 * @return S46_C15004_PageAction|null
	 */
	protected function requestToAction( Nife_HTTP_Request $request, $path, array $params ) {
		$params['basePath'] = $this->basePath($request);
		switch( $path ) {
			case '':
			case '/':
			case '/imports':
				return new S46_C15004_PageAction_ShowImportsPage($this->registry, $params);
			case '/import':
				return new S46_C15004_PageAction_ShowDocumentPage($this->registry, $params);
			case '/subject':
				return new S46_C15004_PageAction_ShowSubjectPage($this->registry, $params);
			case '/part':
				return new S46_C15004_PageAction_ShowPartPage($this->registry, $params);
			case '/parts':
				return new S46_C15004_PageAction_ShowPartsPage($this->registry, $params);
			case '/group':
				return new S46_C15004_PageAction_ShowGroupPage($this->registry, $params);
			default:
				return null;
		}
	}

	/** Path from the request (never ambient superglobals, so a foreign
	 *  Nife_HTTP_Request routes on its own URI). */
	protected function pathInfo( Nife_HTTP_Request $request ) {
		if( $request instanceof S46_C15004_Request ) return $request->getPathInfo();
		$path = parse_url($request->getUri(), PHP_URL_PATH);
		return ($path === null || $path === false) ? '/' : $path;
	}

	protected function queryParams( Nife_HTTP_Request $request ) {
		if( $request instanceof S46_C15004_Request ) return $request->getParams();
		$query = [];
		$qs = parse_url($request->getUri(), PHP_URL_QUERY);
		if( $qs ) parse_str($qs, $query);
		return $query;
	}

	/** Mount prefix for generated links, from the request (empty for foreign ones). */
	protected function basePath( Nife_HTTP_Request $request ) {
		return $request instanceof S46_C15004_Request ? $request->getBasePath() : '';
	}

	protected function isStaticAsset( $path ) {
		if( $path === '' || $path === '/' || strpos($path, '..') !== false ) return false;
		return is_file($this->registry->rootPath('www'.$path));
	}
}
