<?php

/**
 * Loads TOGETLTSV 202601 streams into the statement table.
 *
 * The statement table mirrors the five stream columns exactly:
 *   source location subject predicate object
 * Each term's leading token has its `#alias` prefixes expanded to full
 * URIs; a `|`-separated datatype suffix (valid only on `data:` literals,
 * where `|` cannot appear in a URI) is left verbatim. Identical rows are
 * indistinguishable, so there is no surrogate id: INSERT OR IGNORE on the
 * five-column primary key makes reloads idempotent.
 *
 * This is deliberately the only place TOGETLTSV is understood, so the same
 * code backs both the CLI (util/load-togetltsv) and any future web-triggered
 * reload.
 */
class S46_C15004_Importer extends S46_C15004_Component
{
	public const FORMAT_IRI = 'urn:uuid:b783bac7-58e9-4340-93ef-7973914732d5';

	protected $seenFormats = [];

	/**
	 * Import each stream file, creating the schema if needed.
	 * @param string[] $paths
	 * @return array{rows:int,skipped:int,streams:int}
	 */
	public function importFiles( array $paths ) {
		$pdo = $this->openWriter();
		$this->ensureSchema($pdo);
		$rows = 0;
		$skipped = 0;
		foreach( $paths as $path ) {
			$result = $this->importFile($pdo, $path);
			$rows += $result['rows'];
			$skipped += $result['skipped'];
		}
		return ['rows'=>$rows, 'skipped'=>$skipped, 'streams'=>count($paths)];
	}

	/**
	 * @return PDO a writable connection (Database::path is shared, but that
	 * component opens read-only, so we open our own).
	 */
	protected function openWriter() {
		$path = $this->registry->database->path();
		$dir = dirname($path);
		if( !is_dir($dir) ) mkdir($dir, 0777, true);
		$pdo = new PDO('sqlite:'.$path);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		return $pdo;
	}

	protected function ensureSchema( PDO $pdo ) {
		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS statement ('
			.'source TEXT NOT NULL,'
			.'location TEXT NOT NULL,'
			.'subject TEXT NOT NULL,'
			.'predicate TEXT NOT NULL,'
			.'object TEXT NOT NULL,'
			.'PRIMARY KEY (source, location, subject, predicate, object)'
			.')'
		);
	}

	/**
	 * @return array{rows:int,skipped:int} rows inserted vs. ignored duplicates.
	 */
	public function importFile( PDO $pdo, $path ) {
		if( !is_file($path) ) throw new RuntimeException("Stream not found: {$path}");
		$aliases = [];
		$insert = $pdo->prepare(
			'INSERT OR IGNORE INTO statement'
			.' (source, location, subject, predicate, object)'
			.' VALUES (?, ?, ?, ?, ?)'
		);
		$inserted = 0;
		$ignored = 0;
		$lineno = 0;

		$pdo->beginTransaction();
		try {
			$fh = fopen($path, 'r');
			while( ($line = fgets($fh)) !== false ) {
				$lineno++;
				$trimmed = trim($line);
				if( $trimmed === '' ) continue;

				if( $trimmed[0] === '#' ) {
					$parts = preg_split('/\s+/', $trimmed);
					if( $parts[0] === '#format' ) {
						$this->checkFormat($parts, $path, $lineno);
					} else if( $parts[0] === '#alias' ) {
						if( count($parts) !== 3 ) {
							throw new RuntimeException(
								"{$path}:{$lineno}: #alias needs a name and a target");
						}
						$aliases[$parts[1]] = $this->expandHead($parts[2], $aliases);
					}
					// other directives and comments are ignored
					continue;
				}

				$cols = preg_split('/\s+/', $trimmed);
				if( count($cols) !== 5 ) {
					throw new RuntimeException(
						"{$path}:{$lineno}: expected 5 columns, got ".count($cols));
				}
				list($srcRaw, $location, $subject, $predicate, $object) = $cols;
				$vals = [
					$this->expandHead($srcRaw, $aliases),
					$location,
					$this->expandHead($subject, $aliases),
					$this->expandHead($predicate, $aliases),
					$this->expandHead($object, $aliases),
				];
				$insert->execute($vals);
				if( $insert->rowCount() > 0 ) $inserted++;
				else $ignored++;
			}
			fclose($fh);
			$pdo->commit();
		} catch( Exception $e ) {
			if( $pdo->inTransaction() ) $pdo->rollBack();
			throw $e;
		}
		return ['rows'=>$inserted, 'skipped'=>$ignored];
	}

	protected function checkFormat( array $parts, $path, $lineno ) {
		if( count($parts) < 2 ) {
			throw new RuntimeException("{$path}:{$lineno}: #format needs a format IRI");
		}
		if( $parts[1] !== self::FORMAT_IRI ) {
			throw new RuntimeException(
				"{$path}:{$lineno}: unsupported TOGETLTSV format {$parts[1]}"
				." (expected ".self::FORMAT_IRI.")");
		}
	}

	/**
	 * Expand `#alias` prefixes on a single term. A term may be a `|` pipeline
	 * of refs; we expand the leading ref (before the first `|`) and leave the
	 * rest (a `data:` literal's datatype) verbatim.
	 */
	protected function expandHead( $token, array $aliases ) {
		$bar = strpos($token, '|');
		if( $bar === false ) return $this->expandAlias($token, $aliases);
		$head = $this->expandAlias(substr($token, 0, $bar), $aliases);
		return $head.substr($token, $bar);
	}

	/**
	 * Alias expansion, matching the importer's AliasTable: an exact alias
	 * match returns its target; otherwise the longest namespace alias (one
	 * ending in ':', '#', or '/') that prefixes the token replaces its head.
	 */
	protected function expandAlias( $token, array $aliases ) {
		$best = null;
		foreach( $aliases as $alias => $target ) {
			if( $token === $alias ) return $target;
			if( $this->isNamespaceAlias($alias) && strpos($token, $alias) === 0 ) {
				if( $best === null || strlen($alias) > strlen($best) ) $best = $alias;
			}
		}
		if( $best === null ) return $token;
		return $aliases[$best].substr($token, strlen($best));
	}

	protected function isNamespaceAlias( $alias ) {
		$last = substr($alias, -1);
		return $last === ':' || $last === '#' || $last === '/';
	}
}
