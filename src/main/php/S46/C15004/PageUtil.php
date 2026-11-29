<?php

/**
 * View rendering and presentation helpers shared by page actions.
 *
 * Views are plain PHP files under src/views/php; emitView extracts the params
 * (plus $PU and $params) and includes the template, streaming to output.
 * URIs are stored fully expanded in the DB, so display-only prefix
 * compression happens here, never in the data.
 */
class S46_C15004_PageUtil extends S46_C15004_Component
{
	/** Display-only prefix compression; keys are prefixes, values short forms. */
	protected static $displayPrefixes = [
		'tag:nuke24.net,2026-11:togetl:tef:' => 'tef:',
		'tag:nuke24.net,2026-11:togetl:' => 'togetl:',
		'tag:nuke24.net,2026-11:3dparts:' => '3dparts:',
		'tag:nuke24.net,2026-11:general:' => 'general:',
		// Canonical short names (how these subjects are written in source TEF),
		// for display. The file aliases (e.g. `wsitem:` in #alias tables) are a
		// separate concern; see the document view for file fidelity.
		'urn:oid:1.3.6.1.4.1.44848.265.' => 'p',
		'urn:oid:1.3.6.1.4.1.44848.260.' => 'WSITEM-',
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#' => 'rdf:',
		'http://www.w3.org/2000/01/rdf-schema#' => 'rdfs:',
		'http://www.w3.org/2001/XMLSchema#' => 'xsd:',
	];

	protected $params;

	public function __construct( S46_C15004_Registry $registry, array $params = [] ) {
		parent::__construct($registry);
		$this->params = $params;
	}

	public function templateFile( $viewName ) {
		$file = $this->registry->getViewTemplateDirectory().'/'.$viewName.'.php';
		if( !file_exists($file) ) {
			throw new RuntimeException("No view template for '{$viewName}': {$file}");
		}
		return $file;
	}

	/** Merge explicit params with page params + $PU, and the self-reference. */
	protected function fortifyViewParams( array $params ) {
		$params = $params + $this->params + ['PU' => $this];
		$params['params'] = $params;
		return $params;
	}

	/**
	 * Include a view, streaming straight to php://output (no buffering).
	 * The primitive; viewBlob() wraps this for Nife responses.
	 */
	public function emitView( $viewName, array $params = [] ) {
		$params = $this->fortifyViewParams($params);
		extract($params, EXTR_SKIP);
		include $this->templateFile($viewName);
	}

	/**
	 * A view as a Nife_Blob. Nife_OutputBlob is echo-aware: when the response is
	 * sent via Nife_Util::outputResponse this streams with no buffering at all;
	 * only if something stringifies it (an embedding host wanting a body
	 * string) do ob_* functions capture it then.
	 */
	public function viewBlob( $viewName, array $params = [] ) {
		$params = $this->fortifyViewParams($params);
		return new Nife_OutputBlob(function() use ( $viewName, $params ) {
			extract($params, EXTR_SKIP);
			include $this->templateFile($viewName);
		});
	}

	public function emitHtmlBoilerplate( $title, array $params = [] ) {
		$this->renderInto('html-boilerplate', ['title'=>$title] + $params);
	}
	public function emitHtmlFooter( array $params = [] ) {
		$this->renderInto('html-footer', $params);
	}

	/** Include a sub-view inline (echoes; call from within a view render). */
	public function renderInto( $viewName, array $params = [] ) {
		$this->emitView($viewName, $params);
	}

	/** Escape a scalar for HTML text. */
	public function e( $value ) {
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/** Build an app URL from the current script base. */
	public function url( $path, array $query = [] ) {
		$base = $this->basePath();
		$qs = $query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
		return $base.$path.$qs;
	}

	protected function basePath() {
		if( isset($this->params['basePath']) ) return rtrim($this->params['basePath'], '/');
		return '';
	}

	public function subjectUrl( $uri ) {
		return $this->url('/subject', ['uri'=>$uri]);
	}
	public function importUrl( $source ) {
		return $this->url('/import', ['source'=>$source]);
	}

	/** Link an IDB ref; literals/blanks are shown as text, refs as links. */
	public function refLink( $idbRef ) {
		if( $this->isLiteral($idbRef) || $this->isBlank($idbRef) ) {
			return '<span class="ref-value">'.$this->e($idbRef).'</span>';
		}
		return '<a class="uri" href="'.$this->e($this->subjectUrl($idbRef)).'">'
			.$this->e($this->shortUri($idbRef)).'</a>';
	}

	public function shortUri( $uri ) {
		foreach( self::$displayPrefixes as $prefix => $short ) {
			if( strpos($uri, $prefix) === 0 ) return $short.substr($uri, strlen($prefix));
		}
		return $uri;
	}

	public function isLiteral( $ref ) {
		return strpos($ref, 'data:') === 0;
	}
	public function isBlank( $ref ) {
		return strpos($ref, '_:') === 0;
	}
}
