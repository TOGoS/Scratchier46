<?php

/**
 * Detects the flavor of a free-text description and renders it as an HTML
 * fragment.
 *
 * Descriptions come in a few flavors: Markdown, Org, plain text, and the
 * occasional HTML fragment. The authoritative hint is the media type a data:
 * URI carries in its own type slot (`data:text/markdown,...`), read by
 * toHtmlRef(); the document-level `content-type:` header (database predicate
 * togetl:contentType) is a legacy fallback the architect hopes to retire;
 * otherwise we guess — that guess is detect(), the only heuristic left here.
 *
 * Rich text is parsed for real by togos/tsoft1009 (org/markdown -> model tree
 * -> HTMLEmitter, wrapped as a Fragment root so we get body-only output). The
 * library taints every parse; we vet via its Transform_RefRewriting with
 * urlPolicy() (unsafe live URLs park to data-naughty-* attributes), untaint,
 * and emit — the emitters refuse tainted input, so the "have you sanitized?"
 * question cannot be skipped by accident. Parse warnings surface as visible
 * <div class="c15005-warning"> by the emitter's own convention — deliberate
 * for now (our sources are self-annotating).
 *
 * Remaining stopgaps: the HTML fragment path trusts its source outright
 * (TS1009's HTML parser is the library's named gap), and detect() cannot
 * resolve genuinely ambiguous syntax.
 */
class TOGoS_TS1010_DescriptionFormatter
{
	// Constants double as recognized togetl:contentType values.
	public const PLAIN = 'text/plain';
	public const MARKDOWN = 'text/markdown';
	public const ORG = 'text/org';
	public const HTML = 'text/html';

	/**
	 * Render a stored IDB-ref literal as HTML. Type precedence: the ref's own
	 * embedded media type (`data:text/markdown,...`), then $fallback (e.g. a
	 * document-level togetl:contentType, which we hope to retire), then
	 * detect().
	 */
	public static function toHtmlRef( $idbRef, $fallback = null, $ref = 'description' ) {
		$type = TOGoS_TS1010_PageUtil::mediaTypeOf($idbRef) ?: $fallback;
		return self::toHtml(TOGoS_TS1010_PageUtil::literalText($idbRef), $type, $ref);
	}

	/**
	 * Render $text as an HTML fragment (no wrapping <div>; callers supply it).
	 * $declared, e.g. a togetl:contentType value, wins over detection;
	 * $ref labels the source for provenance in any emitted parse warnings.
	 * Prefer toHtmlRef() when the undecoded IDB ref is at hand.
	 */
	public static function toHtml( $text, $declared = null, $ref = 'description' ) {
		switch( self::resolveType($text, $declared) ) {
			case self::HTML:
				// TODO sanitize with a real allowlist (strip scripts, unsafe URL
				// schemes, event handlers) rather than trusting the source;
				// waiting on TS1009's HTML parser, per its README.
				return $text;
			case self::MARKDOWN:
				return self::renderParsed(
					TOGoS_TS1009_Parser_MarkdownParser::parse($text, $ref));
			case self::ORG:
				return self::renderParsed(TOGoS_TS1009_Parser_OrgTransform::associate(
					TOGoS_TS1009_Parser_OrgParser::parse($text, $ref)));
			case self::PLAIN:
			default:
				return self::renderPlain($text);
		}
	}

	/**
	 * Guess the flavor of $text. The remaining ambiguity is fundamental, not
	 * a parser gap: bare emphasis like "*very* thin" is valid in Markdown, in
	 * Org, and in neither as prose — no parser can pick, so we default to the
	 * safe (plain) reading and let declared content-types opt into rich.
	 */
	public static function detect( $text ) {
		$t = ltrim($text);
		if( $t === '' ) return self::PLAIN;
		if( $t[0] === '<' ) return self::HTML;
		if( preg_match('/^\*+\s+/m', $t) || strpos($t, '[[') !== false
			|| strpos($t, ':PROPERTIES:') !== false ) {
			return self::ORG;
		}
		if( preg_match('/^#{1,6}\s+/m', $t) || strpos($t, '![') !== false
			|| preg_match('/\[[^\]]+\]\([^)]+\)/', $t) || preg_match('/^\s*[-*]\s+/m', $t) ) {
			return self::MARKDOWN;
		}
		return self::PLAIN;
	}

	/**
	 * RefRewriting policy: script-scheme URLs (javascript:, vbscript:, and
	 * evasion forms like java\tscript: — detection delegated to the library's
	 * isScriptSchemeUrl) plus file: lose their live URL and park the original
	 * in Attr:naughty (rendered as data-naughty-href/src: visible in page
	 * source, inert). data: URLs deliberately stay live per the library's
	 * documented stance — browsers refuse top-level data: navigation and
	 * data:image inline srcs are legitimate. Idempotent: nodes with no live
	 * URL pass through, preserving anything already parked.
	 */
	public static function urlPolicy( array $ref ) {
		$url = $ref['actual'] ?? null;
		if( $url === null ) return $ref;
		$stripped = str_replace(["\t", "\n", "\r"], '', ltrim($url));
		if( TOGoS_TS1009_Transform_RefRewriting::isScriptSchemeUrl($url)
			|| preg_match('#^file:#i', $stripped) ) {
			return ['type' => $ref['type'], 'actual' => null, 'naughty' => $url];
		}
		return $ref;
	}

	private static function resolveType( $text, $declared ) {
		foreach( [ self::PLAIN, self::MARKDOWN, self::ORG, self::HTML ] as $type ) {
			if( $declared !== null && stripos($declared, $type) !== false ) return $type;
		}
		return self::detect($text);
	}

	/**
	 * Vet the freshly-parsed (tainted) tree, declare it safe by our policy,
	 * re-root as a Fragment for body-only output, and emit.
	 */
	private static function renderParsed( array $tree ) {
		$tree = TOGoS_TS1009_Transform_RefRewriting::rewrite($tree, [self::class, 'urlPolicy']);
		$tree = TOGoS_TS1009_Common_Taint::untaint($tree);
		$fragment = [
			'classRef' => TOGoS_TS1009_Common_NodeTypes::FRAGMENT,
			'children' => $tree['children'] ?? [],
		];
		return (string) TOGoS_TS1009_Emitter_HTMLEmitter::format($fragment);
	}

	private static function renderPlain( $text ) {
		return nl2br(self::escape($text), false);
	}

	private static function escape( $text ) {
		return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
