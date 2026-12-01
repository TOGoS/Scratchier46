<?php

/**
 * TOGETLTSV 202601 parser: turns text lines into five-column rows. No I/O.
 *
 * Each data line is five whitespace-separated columns:
 *   source location subject predicate object
 * Every term's leading token has its `#alias` prefixes expanded to full URIs; a
 * `|`-separated suffix (only valid on `data:` literals, where `|` cannot appear
 * in a URI) is left verbatim. Blank lines, comments, and non-#alias/#format
 * directives yield null.
 *
 * Two uses: collect rows via parseLine()/parseAll(), or stream them by
 * constructing with a downstream row sink and invoking the parser per line.
 */
class TOGoS_TS1010_TOGETLTSVParser
{
	public const FORMAT_URI = 'urn:uuid:b783bac7-58e9-4340-93ef-7973914732d5';

	/** @var array<string,string> alias-name => expanded target */
	private $aliases = [];

	/** @var callable(array|null $row):void downstream row sink */
	private $downstream;

	/** @var int lines fed so far (1-based); used in error messages */
	private $lineno = 0;

	/**
	 * @param callable|null $downstream receives each parsed row (5 strings), and
	 *        null at end-of-input; defaults to a no-op so the parser can be used
	 *        purely for its return value.
	 */
	public function __construct( ?callable $downstream = null ) {
		$this->downstream = $downstream ?: function( $row ) {};
	}

	/**
	 * Streaming entry point: consume one line, or null for end-of-input.
	 * The parsed row (and the EOF null) is forwarded to the downstream sink.
	 * @param string|null $line
	 * @return array|null the parsed row, or null for blank/directive/EOF.
	 */
	public function __invoke( $line ) {
		if( $line === null ) {
			($this->downstream)(null);
			return null;
		}
		$this->lineno++;
		$row = $this->parseLine($line, $this->lineno);
		if( $row !== null ) ($this->downstream)($row);
		return $row;
	}

	/**
	 * Parse one line into a row, or null for blank/comment/directive. Accumulates
	 * `#alias` state.
	 * @param int $lineno 1-based, used in error messages.
	 * @throws RuntimeException on malformed #format/#alias or wrong column count.
	 */
	public function parseLine( $line, $lineno ) {
		$trimmed = trim($line);
		if( $trimmed === '' ) return null;

		if( $trimmed[0] === '#' ) {
			$parts = preg_split('/\s+/', $trimmed);
			if( $parts[0] === '#format' ) {
				$this->checkFormat($parts, $lineno);
			} else if( $parts[0] === '#alias' ) {
				if( count($parts) !== 3 ) {
					throw new RuntimeException("line {$lineno}: #alias needs a name and a target");
				}
				$this->aliases[$parts[1]] = self::expandHead($parts[2], $this->aliases);
			}
			return null;
		}

		$cols = preg_split('/\s+/', $trimmed);
		if( count($cols) !== 5 ) {
			throw new RuntimeException("line {$lineno}: expected 5 columns, got ".count($cols));
		}
		return [
			self::expandHead($cols[0], $this->aliases),
			$cols[1],
			self::expandHead($cols[2], $this->aliases),
			self::expandHead($cols[3], $this->aliases),
			self::expandHead($cols[4], $this->aliases),
		];
	}

	/**
	 * Reset state and collect rows from the given lines, without a downstream sink.
	 * @param string[] $lines @return array[] five-element rows
	 */
	public function parseAll( array $lines ) {
		$this->aliases = [];
		$this->lineno = 0;
		$rows = [];
		foreach( array_values($lines) as $index => $line ) {
			$row = $this->parseLine($line, $index + 1);
			if( $row !== null ) $rows[] = $row;
		}
		return $rows;
	}

	private function checkFormat( array $parts, $lineno ) {
		if( count($parts) !== 2 ) {
			throw new RuntimeException("line {$lineno}: #format needs exactly one format URI");
		}
		if( $parts[1] !== self::FORMAT_URI ) {
			throw new RuntimeException(
				"line {$lineno}: unsupported TOGETLTSV format {$parts[1]}"
				." (expected ".self::FORMAT_URI.")");
		}
	}

	/**
	 * Expand `#alias` prefixes on a term. A term may be a `|` pipeline of refs;
	 * expand the leading ref (before the first `|`) and leave the rest verbatim.
	 */
	public static function expandHead( $token, array $aliases ) {
		$bar = strpos($token, '|');
		if( $bar === false ) return self::expandAlias($token, $aliases);
		$head = self::expandAlias(substr($token, 0, $bar), $aliases);
		return $head.substr($token, $bar);
	}

	/**
	 * Alias expansion: an exact alias match returns its target; otherwise the
	 * longest namespace alias (one ending in ':', '#', or '/') that prefixes the
	 * token replaces its head. Unmatched tokens pass through unchanged.
	 */
	public static function expandAlias( $token, array $aliases ) {
		$best = null;
		foreach( $aliases as $alias => $target ) {
			if( $token === $alias ) return $target;
			if( self::isNamespaceAlias($alias) && strpos($token, $alias) === 0 ) {
				if( $best === null || strlen($alias) > strlen($best) ) $best = $alias;
			}
		}
		if( $best === null ) return $token;
		return $aliases[$best].substr($token, strlen($best));
	}

	public static function isNamespaceAlias( $alias ) {
		$last = substr($alias, -1);
		return $last === ':' || $last === '#' || $last === '/';
	}
}
