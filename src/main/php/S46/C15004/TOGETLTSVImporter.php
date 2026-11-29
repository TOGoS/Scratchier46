<?php

/**
 * Loads TOGETLTSV streams into the statement table.
 *
 * Pipeline (all streaming; nothing is held in memory in full):
 *   Nife_Blob --writeTo--> S46_C15004_LineSplitter --lines-->
 *   S46_C15004_TOGETLTSVParser --rows--> S46_C15004_DBStatementInserter --> PDO
 *
 * importBlob() does no filesystem I/O (it reads from any Nife_Blob); the only
 * remaining side effect is the SQLite write, so the whole path is testable
 * against an in-memory database.
 *
 * The statement table mirrors the five stream columns exactly (source, location,
 * subject, predicate, object); leading `#alias` refs are expanded and a
 * `|`-separated datatype suffix is left verbatim. Identical rows are
 * indistinguishable, so there is no surrogate id: INSERT OR IGNORE on the
 * five-column primary key makes reloads idempotent.
 *
 * This is the only place TOGETLTSV is loaded, backing both the CLI
 * (util/load-togetltsv) and any future web-triggered reload.
 *
 * @see S46_C15004_TOGETLTSVParser     pure line grammar
 * @see S46_C15004_LineSplitter        chunk -> line streaming stage
 * @see S46_C15004_DBStatementInserter row -> SQLite insert terminal
 */
class S46_C15004_TOGETLTSVImporter extends S46_C15004_Component
{
	public const FORMAT_IRI = S46_C15004_TOGETLTSVParser::FORMAT_IRI;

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
		// Each stage is invokable and constructed with the next, so the chain
		// reads like the pipeline it runs: blob -> lines -> rows -> DB.
		$sink = new S46_C15004_DBStatementInserter($pdo);
		$parser = new S46_C15004_TOGETLTSVParser($sink);
		$splitter = new S46_C15004_LineSplitter($parser);

		$pdo->beginTransaction();
		try {
			$blob->writeTo($splitter);
			// Invoking the head of the chain with null flushes any partial last
			// line, then propagates EOF down (splitter -> parser -> sink).
			$splitter(null);
			$pdo->commit();
		} catch( Exception $e ) {
			if( $pdo->inTransaction() ) $pdo->rollBack();
			throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
		}
		return $sink->stats();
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
