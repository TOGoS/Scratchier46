<?php

/**
 * Loads TOGETLTSV streams into the statement table.
 *
 * The read side is expressed as Nife blobs (see S46_C15004_TogetltsvParser for
 * the pure line grammar), so importBlob does no filesystem I/O. The write side
 * is the statement table, which is inherently a side effect, so the whole
 * importer's behavior is only free of I/O when handed an in-memory PDO.
 *
 * The statement table mirrors the five stream columns exactly (source, location,
 * subject, predicate, object); each term's leading token has its `#alias`
 * prefixes expanded, while a `|`-separated datatype suffix is left verbatim.
 * Identical rows are indistinguishable, so there is no surrogate id: INSERT OR
 * IGNORE on the five-column primary key makes reloads idempotent.
 *
 * This is the only place TOGETLTSV is loaded, backing both the CLI
 * (util/load-togetltsv) and any future web-triggered reload.
 *
 * @see S46_C15004_TogetltsvParser for the pure parsing/alias logic.
 */
class S46_C15004_Importer extends S46_C15004_Component
{
	public const FORMAT_IRI = S46_C15004_TogetltsvParser::FORMAT_IRI;

	public static function ensureSchema( PDO $pdo ) {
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
	 * Import one stream blob into an already-open, schema-initialized PDO.
	 * @param Nife_Blob $blob stream contents.
	 * @param string $label name for error messages (e.g. the source path).
	 * @return array{rows:int,skipped:int} inserted vs. ignored duplicate rows.
	 */
	public function importBlob( PDO $pdo, Nife_Blob $blob, $label = '<stream>' ) {
		$insert = $pdo->prepare(
			'INSERT OR IGNORE INTO statement'
			.' (source, location, subject, predicate, object)'
			.' VALUES (?, ?, ?, ?, ?)'
		);
		$parser = new S46_C15004_TogetltsvParser();
		$lines = explode("\n", Nife_Util::stringifyBlob($blob));

		$inserted = 0;
		$ignored = 0;
		$pdo->beginTransaction();
		try {
			$lineno = 0;
			foreach( $lines as $line ) {
				$lineno++;
				try {
					$row = $parser->parseLine($line, $lineno);
				} catch( RuntimeException $e ) {
					throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
				}
				if( $row === null ) continue;
				$insert->execute($row);
				if( $insert->rowCount() > 0 ) $inserted++;
				else $ignored++;
			}
			$pdo->commit();
		} catch( Exception $e ) {
			if( $pdo->inTransaction() ) $pdo->rollBack();
			throw $e;
		}
		return ['rows'=>$inserted, 'skipped'=>$ignored];
	}

	/**
	 * Import a stream file. Convenience over importBlob for the CLI.
	 * @return array{rows:int,skipped:int}
	 */
	public function importFile( PDO $pdo, $path ) {
		if( !is_file($path) ) throw new RuntimeException("Stream not found: {$path}");
		return $this->importBlob($pdo, new Nife_FileBlob($path), $path);
	}

	/**
	 * Import several stream files, opening the configured database and creating
	 * the schema first. Returns an aggregate summary.
	 * @param string[] $paths
	 * @return array{rows:int,skipped:int,streams:int}
	 */
	public function importFiles( array $paths ) {
		$pdo = $this->openWriter();
		self::ensureSchema($pdo);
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
	 * @return PDO a writable connection to the configured database.
	 * (Database::path is shared, but that component opens read-only.)
	 */
	protected function openWriter() {
		$path = $this->registry->database->path();
		$dir = dirname($path);
		if( !is_dir($dir) ) mkdir($dir, 0777, true);
		$pdo = new PDO('sqlite:'.$path);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		return $pdo;
	}
}
