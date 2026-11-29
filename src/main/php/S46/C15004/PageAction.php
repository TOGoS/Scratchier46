<?php

/**
 * Base for page actions. A page action is a TOGoS_Action whose __invoke
 * returns a Nife_HTTP_Response, so callers (the CLI, another website, or
 * www/bootstrap.php) all consume the same API.
 *
 * Concrete actions implement getTemplateName() and getTemplateParameters();
 * __invoke renders that view to a Nife response body, or a 400 if a required
 * parameter is missing.
 */
abstract class S46_C15004_PageAction extends S46_C15004_Component implements TOGoS_Action
{
	protected $params;
	protected $pageUtil;

	public function __construct( S46_C15004_Registry $registry, array $params = [] ) {
		parent::__construct($registry);
		$this->params = $params;
		$this->pageUtil = new S46_C15004_PageUtil($registry, $params);
	}

	protected abstract function getTemplateName();
	protected abstract function getTemplateParameters();

	/** @return Nife_HTTP_Response */
	public function __invoke() {
		try {
			$params = $this->getTemplateParameters();
		} catch( S46_C15004_BadRequestException $e ) {
			return $this->errorResponse(400, $e->getMessage());
		}
		$html = $this->pageUtil->renderView($this->getTemplateName(), $params);
		return Nife_Util::httpResponse(200, $html, 'text/html; charset=utf-8');
	}

	/**
	 * Required query parameter, trimmed.
	 * @throws S46_C15004_BadRequestException if absent or empty.
	 */
	protected function requireParam( $name ) {
		$raw = $this->params[$name] ?? '';
		if( !is_string($raw) || trim($raw) === '' ) {
			throw new S46_C15004_BadRequestException("Missing required query parameter: {$name}");
		}
		return trim($raw);
	}

	/** @return Nife_HTTP_Response a plain-text error page. */
	protected function errorResponse( $status, $message ) {
		return Nife_Util::httpResponse($status, $message, 'text/plain; charset=utf-8');
	}
}
