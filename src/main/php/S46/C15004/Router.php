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
		$action = $this->requestToAction($path, $params);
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
	protected function requestToAction( $path, array $params ) {
		$params['basePath'] = $this->basePath();
		switch( $path ) {
			case '':
			case '/':
			case '/imports':
				return new S46_C15004_PageAction_ShowImportsPage($this->registry, $params);
			case '/import':
				return new S46_C15004_PageAction_ShowDocumentPage($this->registry, $params);
			case '/subject':
				return new S46_C15004_PageAction_ShowSubjectPage($this->registry, $params);
			default:
				return null;
		}
	}

	/** Path info from the request. */
	protected function pathInfo( Nife_HTTP_Request $request ) {
		if( $request instanceof S46_C15004_Request ) return $request->getPathInfo();
		return isset($_SERVER['REQUEST_URI'])
			? (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/') : '/';
	}

	protected function queryParams( Nife_HTTP_Request $request ) {
		if( $request instanceof S46_C15004_Request ) return $request->getParams();
		$query = [];
		if( isset($_SERVER['QUERY_STRING']) ) parse_str($_SERVER['QUERY_STRING'], $query);
		return $query;
	}

	/** Directory the app is served under, so generated links work in subdirs. */
	protected function basePath() {
		$script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
		return rtrim(str_replace('\\', '/', dirname($script)), '/');
	}

	protected function isStaticAsset( $path ) {
		if( $path === '' || $path === '/' ) return false;
		$file = S46_C15004_ROOT_DIR.'/www'.$path;
		return $path !== '/' && is_file($file);
	}
}
