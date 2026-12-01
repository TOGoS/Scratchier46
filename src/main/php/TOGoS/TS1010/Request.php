<?php

/**
 * A Nife request built from PHP superglobals (Nife_FancyRequest::fromSuperGlobals
 * is broken in nife 0.2.12). Beyond Nife_HTTP_Request it exposes path info and
 * query params for routing.
 */
class TOGoS_TS1010_Request implements Nife_HTTP_Request
{
	protected $method;
	protected $pathInfo;
	protected $queryString;
	protected $params;
	protected $headers;

	public function __construct( $method, $pathInfo, $queryString = '', array $params = [], array $headers = [] ) {
		$this->method = strtoupper($method);
		$this->pathInfo = $pathInfo;
		$this->queryString = $queryString;
		$this->params = $params;
		$this->headers = $headers;
	}

	public static function fromGlobals() {
		$server = isset($_SERVER) ? $_SERVER : [];
		$uriPath = isset($server['REQUEST_URI'])
			? (parse_url($server['REQUEST_URI'], PHP_URL_PATH) ?: '/')
			: '/';
		// Prefer PATH_INFO (Apache + `php -S ... script.php` clean paths).
		$pathInfo = (isset($server['PATH_INFO']) && $server['PATH_INFO'] !== '')
			? $server['PATH_INFO']
			: $uriPath;
		// Strip a leading router-script path only when it is a real .php file
		// that is a proper prefix of the request (Apache rewriting to
		// bootstrap.php). Under `php -S -t www router.php`, SCRIPT_NAME equals
		// the request path, so we must NOT strip it there.
		$script = isset($server['SCRIPT_NAME']) ? $server['SCRIPT_NAME'] : '';
		if( $script !== '' && $script !== $pathInfo
			&& preg_match('/\.php$/', $script) && strpos($pathInfo, $script) === 0 ) {
			$pathInfo = substr($pathInfo, strlen($script));
		}
		if( $pathInfo === '' ) $pathInfo = '/';
		$queryString = isset($server['QUERY_STRING']) ? $server['QUERY_STRING'] : '';
		$params = isset($_GET) ? $_GET : [];
		$headers = self::collectHeaders($server);
		return new self(
			isset($server['REQUEST_METHOD']) ? $server['REQUEST_METHOD'] : 'GET',
			$pathInfo, $queryString, $params, $headers
		);
	}

	protected static function collectHeaders( array $server ) {
		$headers = [];
		foreach( $server as $k => $v ) {
			if( strpos($k, 'HTTP_') === 0 ) {
				$name = strtolower(str_replace('_', '-', substr($k, 5)));
				$headers[$name] = $v;
			}
		}
		return $headers;
	}

	// --- Nife_HTTP_Request ---
	public function getMethod() { return $this->method; }
	/** Path+query, not a fully-qualified URI (scheme/host unknown from superglobals). */
	public function getUri() {
		return $this->pathInfo . ($this->queryString !== '' ? '?'.$this->queryString : '');
	}
	public function getHeaders() { return $this->headers; }
	public function getContent() { return null; } // read-only browser: no body

	// --- routing helpers (beyond the interface) ---
	public function getPathInfo() { return $this->pathInfo; }
	public function getParams() { return $this->params; }
	public function getParam( $key, $default = null ) {
		return array_key_exists($key, $this->params) ? $this->params[$key] : $default;
	}
}
