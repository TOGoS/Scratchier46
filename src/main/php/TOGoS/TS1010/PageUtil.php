<?php

/**
 * View rendering and presentation helpers shared by page actions.
 *
 * Views are plain PHP files under src/views/php; emitView extracts the params
 * (plus $PU and $params) and includes the template, streaming to output.
 * URIs are stored fully expanded in the DB, so display-only prefix
 * compression happens here, never in the data.
 */
class TOGoS_TS1010_PageUtil extends TOGoS_TS1010_Component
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

	public function __construct( TOGoS_TS1010_Registry $registry, array $params = [] ) {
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
		$this->emitView('html-boilerplate', ['title'=>$title] + $params);
	}
	public function emitHtmlFooter( array $params = [] ) {
		$this->emitView('html-footer', $params);
	}

	/** Escape a scalar for HTML text. */
	public function e( $value ) {
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Build a URL for a generated page. Default is relative to the current
	 * page's directory: all pages are depth-1 siblings under the mount, so
	 * relative links survive whatever prefix reaches the router (subdirectory,
	 * reverse-proxy rewrites, plain root) with no configuration. Pass a
	 * `basePath` param to force absolute links under a known mount prefix
	 * (e.g. an embedding host serving us at a prefix with no trailing slash,
	 * the one case where relative resolution escapes the mount).
	 */
	public function url( $path, array $query = [] ) {
		$qs = $query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
		if( isset($this->params['basePath']) ) {
			return rtrim($this->params['basePath'], '/').$path.$qs;
		}
		// './' makes the relativity explicit; resolution is identical to the
		// bare form and depends only on the browser-visible URL, so any prefix
		// a reverse proxy adds or strips is irrelevant.
		return './'.ltrim($path, '/').$qs;
	}

	public function subjectUrl( $uri ) {
		return $this->url('/subject', ['uri'=>$uri]);
	}
	public function importUrl( $source ) {
		return $this->url('/import', ['source'=>$source]);
	}

	/**
	 * Link an IDB ref; refs become links, literals render as decoded quoted
	 * text with a link to the raw value, blank nodes as plain text. A stored
	 * ref may carry a `|`-pipeline tail (see splitPipeline); hrefs only ever
	 * use the head (the only URI-shaped part), and any tail that the href or
	 * displayed text elides is flagged with a pendingNote().
	 */
	public function refLink( $idbRef ) {
		list($head, $tail) = self::splitPipeline($idbRef);
		if( $this->isLiteral($head) ) {
			return '<span class="literal" title="'.$this->e($idbRef).'">'.
				$this->e(self::literalText($head)).'</span> '.
				'<a class="lit-ref" href="'.$this->e($head).'">ref</a>'.
				($tail !== null ? ' '.$this->pendingNote($tail) : '');
		}
		if( $this->isBlank($idbRef) ) {
			return '<span class="ref-value">'.$this->e($idbRef).'</span>';
		}
		// Subject links address the app, not the raw ref, so the full stored
		// value (pipeline included) is the correct query parameter.
		return '<a class="uri" href="'.$this->e($this->subjectUrl($idbRef)).'">'
			.$this->e($this->shortUri($idbRef)).'</a>';
	}

	/**
	 * Split a stored IDB ref into its head (the only valid URI) and the
	 * `|`-pipeline tail (datatype and possible future annotations). Tail is
	 * null when there is no pipeline or nothing after the bar.
	 */
	public static function splitPipeline( $ref ) {
		$bar = strpos($ref, '|');
		if( $bar === false ) return [$ref, null];
		$tail = substr($ref, $bar + 1);
		return [substr($ref, 0, $bar), $tail === '' ? null : $tail];
	}

	/** Marks a display value whose pipeline tail we deliberately do not interpret yet. */
	public function pendingNote( $tail ) {
		return '<span class="pending" title="pipeline tail: '.$this->e($tail).'">(to be decoded)</span>';
	}

	/**
	 * Decode a data: literal to display text: strip the `data:` scheme, its
	 * mediating comma, and the `|`-pipeline tail (e.g. `|xsd:integer`), then
	 * percent-decode. Splitting on `|` happens BEFORE decoding, so a `%7C`
	 * inside the text survives rather than reading as a delimiter.
	 *
	 * Formally the stored object is a pipeline of `|`-separated URI/URI-like
	 * tokens (see DEVLOG "IDB ref"): the head is the value, trailing segments
	 * describe its datatype (and possibly future annotations). We display the
	 * head only and drop the tail for now; note the tail is stored verbatim
	 * alias-relative (`|xsd:integer`, not the expanded XSD URI; see
	 * TOGETLTSVParser::expandHead). Surfacing datatypes is tracked in TODO.org.
	 *
	 * Trailing whitespace is stripped (display only): many source comments end
	 * in a newline, which would otherwise wrap the closing quote to the next
	 * line. The raw value (encoding and whitespace intact) lives in the ref
	 * link's href and title.
	 */
	public static function literalText( $object ) {
		if( strpos($object, 'data:') !== 0 ) return $object;
		$rest = substr($object, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma !== false ) $rest = substr($rest, $comma + 1);
		$bar = strpos($rest, '|');
		if( $bar !== false ) $rest = substr($rest, 0, $bar);
		return rtrim(rawurldecode($rest));
	}

	/**
	 * The media type in a data: URI's own type slot (`data:text/markdown,...`),
	 * or null when absent/empty (`data:,...`). This is the authoritative
	 * per-value type when a source bothers to carry one: it should outrank the
	 * document-level `togetl:contentType` hint, which in turn outranks guessing.
	 */
	public static function mediaTypeOf( $idbRef ) {
		if( strpos($idbRef, 'data:') !== 0 ) return null;
		$rest = substr($idbRef, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma === false ) return null;
		$type = substr($rest, 0, $comma);
		return $type === '' ? null : $type;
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
