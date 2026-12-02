<?php

/**
 * Base for page actions. A page action is a TOGoS_Action whose __invoke
 * returns a Nife_HTTP_Response, so callers (the CLI, another website, or
 * www/bootstrap.php) all consume the same API.
 *
 * Concrete actions implement getTemplateName() and getTemplateParameters();
 * __invoke wraps the view as a streaming Nife_OutputBlob response, or a 400 if
 * a required parameter is missing. (Caveat of streaming: failures during view
 * rendering happen after headers are sent, so input validation belongs in
 * getTemplateParameters, which runs before anything is emitted.)
 */
abstract class TOGoS_TS1010_PageAction extends TOGoS_TS1010_Component implements TOGoS_Action
{
	/** Query parameters: request INPUT, read only via requireParam(). */
	protected $queryParams;
	protected $pageUtil;

	public function __construct( TOGoS_TS1010_Registry $registry, array $queryParams = [], array $pageUtilParams = [] ) {
		parent::__construct($registry);
		$this->queryParams = $queryParams;
		// Query params are request INPUT and never reach views or PageUtil;
		// $pageUtilParams is the trusted per-instance channel (basePath, etc).
		$this->pageUtil = new TOGoS_TS1010_PageUtil($registry, $pageUtilParams);
	}

	protected abstract function getTemplateName();
	protected abstract function getTemplateParameters();

	/** @return Nife_HTTP_Response */
	public function __invoke() {
		try {
			$viewVars = $this->getTemplateParameters();
		} catch( TOGoS_TS1010_BadRequestException $e ) {
			return $this->errorResponse(400, $e->getMessage());
		}
		return Nife_Util::httpResponse(200,
			$this->pageUtil->viewBlob($this->getTemplateName(), $viewVars),
			'text/html; charset=utf-8');
	}

	/**
	 * Required query parameter, trimmed.
	 * @throws TOGoS_TS1010_BadRequestException if absent or empty.
	 */
	protected function requireParam( $name ) {
		$raw = $this->queryParams[$name] ?? '';
		if( is_array($raw) ) {
			throw new TOGoS_TS1010_BadRequestException(
				"Query parameter '{$name}' repeated; multiple values not supported yet");
		}
		if( !is_string($raw) || trim($raw) === '' ) {
			throw new TOGoS_TS1010_BadRequestException("Missing required query parameter: {$name}");
		}
		return trim($raw);
	}

	/** @return Nife_HTTP_Response a plain-text error page. */
	protected function errorResponse( $status, $message ) {
		return Nife_Util::httpResponse($status, $message, 'text/plain; charset=utf-8');
	}
}
