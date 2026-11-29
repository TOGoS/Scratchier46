<?php

/**
 * TOGETLTSV 202601 parser. Turns text lines into five-column rows; no I/O.
 *
 * Each data line is five whitespace-separated columns:
 *   source location subject predicate object
 * Every term's leading token has its `#alias` prefixes expanded to full URIs;
 * a `|`-separated suffix (only valid on `data:` literals, where `|` cannot
 * appear in a URI) is left verbatim. Blank lines, comments, and non-#alias/
 * #format directives yield null.
 *
 * Usable two ways:
 *  - directly, via parseLine()/parseAll() (pure, good for unit tests); or
 *  - as a streaming stage: constructed with a downstream row sink, then fed
 *    whole lines by invoking it (null to signal end-of-input), pushing each row
 *    straight through so no full row set is ever held in memory.
 *
 * @see S46_C15004_LineSplitter for the chunk->line stage that feeds this one.
 * @see S46_C15004_TOGETLTSVImporter for the SQLite side.
 */
class S46_C15004_TOGETLTSVParser
{
	public const FORMAT_IRI = 'urn:uuid:b783bac7-58e9-4340-93ef-7973914732d5';

	/** @var array alias-name => expanded target */
	private $aliases = [];

	/** @var callable|null(array $row):void downstream row sink (streaming mode) */
	private $rowSink;

	/** @var int lines accepted so far (1-based); used for error messages */
	private $lineno = 0;

	/**
	 * @param callable|null $rowSink receives each parsed row (array of 5 strings).
	 */
	public function __construct( ?callable $rowSink = null ) {
		$this->rowSink = $rowSink;
	}

	/** @return array the aliases accumulated so far (for inspection/debugging). */
	public function getAliases() { return $this->aliases; }

	/**
	 * Streaming entry point: consume one line, or null to signal end-of-input.
	 * Being invokable, a parser can be passed to S46_C15004_LineSplitter's
	 * constructor as its downstream. In streaming mode the parsed row (if any)
	 * is pushed to the row sink. On the EOF marker (null) the parser has no
	 * buffered state to flush, but propagates null downstream so the whole chain
	 * sees end-of-input uniformly (mirroring the Java pipeline stages).
	 * @param string|null $line
	 * @return array|null the parsed row (or null for blank/directive/EOF).
	 */
	public function __invoke( $line ) {
		if( $line === null ) {
			if( $this->rowSink !== null ) call_user_func($this->rowSink, null);
			return null;
		}
		$this->lineno++;
		$row = $this->parseLine($line, $this->lineno);
		if( $row !== null && $this->rowSink !== null ) {
			call_user_func($this->rowSink, $row);
		}
		return $row;
	}

	/**
	 * Parse a single line.
	 * @param string $line  raw line (trailing newline ok).
	 * @param int $lineno   1-based, used only in error messages.
	 * @return array{0:string,1:string,2:string,3:string,4:string}|null
	 *         the five-column row, or null for a blank/comment/directive line.
	 * @throws RuntimeException on malformed format, alias, or column count.
	 */
	public function parseLine( $line, $lineno = 0 ) {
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
	 * Convenience: parse many lines into a flat list of rows, resetting state.
	 * @param string[] $lines
	 * @return array[] five-element rows
	 */
	public function parseAll( array $lines ) {
		$this->aliases = [];
		$this->lineno = 0;
		$rows = [];
		foreach( $lines as $line ) {
			$row = $this->__invoke($line);
			if( $row !== null ) $rows[] = $row;
		}
		$this->__invoke(null);
		return $rows;
	}

	private function checkFormat( array $parts, $lineno ) {
		if( count($parts) < 2 ) {
			throw new RuntimeException("line {$lineno}: #format needs a format IRI");
		}
		if( $parts[1] !== self::FORMAT_IRI ) {
			throw new RuntimeException(
				"line {$lineno}: unsupported TOGETLTSV format {$parts[1]}"
				." (expected ".self::FORMAT_IRI.")");
		}
	}

	/**
	 * Expand `#alias` prefixes on a single term. A term may be a `|` pipeline
	 * of refs; we expand the leading ref (before the first `|`) and leave the
	 * rest (a `data:` literal's datatype) verbatim.
	 */
	public static function expandHead( $token, array $aliases ) {
		$bar = strpos($token, '|');
		if( $bar === false ) return self::expandAlias($token, $aliases);
		$head = self::expandAlias(substr($token, 0, $bar), $aliases);
		return $head.substr($token, $bar);
	}

	/**
	 * Alias expansion: an exact alias match returns its target; otherwise the
	 * longest namespace alias (one ending in ':', '#', or '/') that prefixes
	 * the token replaces its head. Non-matching tokens pass through unchanged.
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
