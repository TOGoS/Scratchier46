<?php

/**
 * Detects the flavor of a free-text description and renders it as an HTML
 * fragment. Pure/static (no I/O), so it is easy to test and reuse.
 *
 * Descriptions come in a few flavors: Markdown, Org, plain text, and the
 * occasional HTML fragment. Sometimes the source TEF declares one via a
 * `content-type:` header (which lands in the database as togetl:contentType),
 * but usually not and we must guess. This is a deliberate STOPGAP: the rich-text
 * rendering is regex-based and incomplete on purpose (see the TODOs).
 */
class S46_C15004_DescriptionFormatter
{
	// Constants double as recognized togetl:contentType values.
	public const PLAIN = 'text/plain';
	public const MARKDOWN = 'text/markdown';
	public const ORG = 'text/org';
	public const HTML = 'text/html';

	/**
	 * Render $text as an HTML fragment (no wrapping <div>; callers supply it).
	 * $declared, e.g. a togetl:contentType value, wins over detection.
	 */
	public static function toHtml( $text, $declared = null ) {
		switch( self::resolveType($text, $declared) ) {
			case self::HTML:
				// TODO sanitize with a real allowlist (strip scripts, unsafe URL
				// schemes, event handlers) rather than trusting the source.
				return $text;
			case self::MARKDOWN:
				return self::renderMarkdown($text);
			case self::ORG:
				return self::renderOrg($text);
			case self::PLAIN:
			default:
				return self::renderPlain($text);
		}
	}

	/** Guess the flavor of $text (see TODO for the ambiguous cases). */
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
		// Bare emphasis like "*very* thin" is valid in both Markdown and Org and in
		// neither as prose; we cannot tell, so default to the safe (plain) reading.
		// TODO real parsing rather than this heuristic.
		return self::PLAIN;
	}

	private static function resolveType( $text, $declared ) {
		foreach( [ self::PLAIN, self::MARKDOWN, self::ORG, self::HTML ] as $type ) {
			if( $declared !== null && stripos($declared, $type) !== false ) return $type;
		}
		return self::detect($text);
	}

	private static function renderPlain( $text ) {
		return nl2br(self::escape($text), false);
	}

	private static function renderMarkdown( $text ) {
		// TODO actually parse Markdown instead of regex transforms on escaped source.
		return self::renderBlocks(self::escape($text), function( $line ) {
			$store = [];
			$line = preg_replace_callback('/(!?)\[([^\]]*)\]\(((?:[^()\s]|\([^()\s]*\))*)\)/',
				function( $m ) use ( &$store ) {
					return self::stash(self::anchor($m[3], $m[2], $m[1] === '!'), $store);
				}, $line);
			$line = preg_replace('/`([^`]+)`/', '<code>$1</code>', $line);
			$line = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/', '<strong>$1$2</strong>', $line);
			$line = preg_replace('/(?<!\*)\*(?!\*)(.+?)\*(?!\*)|(?<!_)_(?!_)(.+?)_(?!_)/', '<em>$1$2</em>', $line);
			return strtr($line, $store);
		});
	}

	private static function renderOrg( $text ) {
		// TODO actually parse Org instead of regex transforms on escaped source.
		return self::renderBlocks(self::escape($text), function( $line ) {
			$store = [];
			$line = preg_replace_callback(
				'/\[\[([^\]]+)](?:\[([^\]]*)])?]/',
				function( $m ) use ( &$store ) {
					$label = isset($m[2]) && $m[2] !== '' ? $m[2] : $m[1];
					return self::stash(self::anchor($m[1], $label, false), $store);
				}, $line);
			$line = preg_replace('/~([^~]+)~|=([^=]+)=/', '<code>$1$2</code>', $line);
			$line = preg_replace('/\*([^*]+)\*/', '<strong>$1</strong>', $line);
			$line = preg_replace('/\/([^\/\s][^\/]*)\//', '<em>$1</em>', $line);
			$line = preg_replace('/\+([^+]+)\+/', '<del>$1</del>', $line);
			return strtr($line, $store);
		});
	}

	/** Hide freshly generated HTML behind a token so later regexes can't mangle it. */
	private static function stash( $html, array &$store ) {
		$token = "\x00".count($store)."\x00";
		$store[$token] = $html;
		return $token;
	}

	/**
	 * Escape-once then turn lines into headings/lists/paragraphs, running each
	 * line's text through $inline. Deliberately minimal (no nested lists).
	 */
	private static function renderBlocks( $escaped, callable $inline ) {
		$out = '';
		$para = [];
		$list = null;
		$closeList = function() use (&$list, &$out) {
			if( $list !== null ) { $out .= "</$list>"; $list = null; }
		};
		$flushPara = function() use (&$para, &$out) {
			if( !empty($para) ) { $out .= '<p>' . implode('<br>', $para) . '</p>'; $para = []; }
		};
		foreach( preg_split('/\r\n|\r|\n/', $escaped) as $line ) {
			$t = trim($line);
			if( $t === '' ) { $flushPara(); $closeList(); continue; }
			if( preg_match('/^(#{1,6}|\*+)\s+(.*)$/', $t, $m) ) {
				$flushPara(); $closeList();
				$level = max(1, min(4, $m[1][0] === '#' ? strlen($m[1]) : strlen($m[1])));
				$out .= "<h$level>" . $inline($m[2]) . "</h$level>";
				continue;
			}
			if( preg_match('/^[-*]\s+(.*)$/', $t, $m) ) {
				$flushPara();
				if( $list !== 'ul' ) { $closeList(); $out .= '<ul>'; $list = 'ul'; }
				$out .= '<li>' . $inline($m[1]) . '</li>';
				continue;
			}
			$para[] = $inline($line);
		}
		$flushPara(); $closeList();
		return $out;
	}

	/**
	 * Build an <a>/<img>, rejecting unsafe URL schemes. CONTRACT: $url and
	 * $label arrive already HTML-escaped (renderBlocks escapes once up front),
	 * so nothing here re-escapes; output is escaped-safe.
	 */
	private static function anchor( $url, $label, $isImage ) {
		if( !self::safeUrl($url) ) return $label;
		return $isImage
			? '<img src="' . $url . '" alt="' . $label . '" loading="lazy">'
			: '<a href="' . $url . '">' . $label . '</a>';
	}

	private static function safeUrl( $url ) {
		return preg_match('#^(https?://|mailto:|/|\#)#i', $url) === 1;
	}

	private static function escape( $text ) {
		return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
