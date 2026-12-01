<?php

/**
 * Loads TOGETLTSV streams into the statement table.
 *
 * Pipeline (all streaming; nothing is held in memory in full):
 *   Nife_Blob -> LineSplitter -> TOGETLTSVParser -> DBStatementInserter -> PDO
 *
 * importBlob() is the core: it does no filesystem I/O (reads any Nife_Blob), so
 * it and the stages below it are testable against an in-memory database.
 * importFile/importFiles add the file layer for the CLI.
 *
 * @see TOGoS_TS1010_TOGETLTSVParser for the five-column grammar and alias rules.
 */
class TOGoS_TS1010_TOGETLTSVImporter extends TOGoS_TS1010_Component
{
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
		$inserter = new TOGoS_TS1010_DBStatementInserter($pdo);
		$parser = new TOGoS_TS1010_TOGETLTSVParser($inserter);
		$splitter = new TOGoS_TS1010_LineSplitter($parser);

		$pdo->beginTransaction();
		try {
			$blob->writeTo($splitter);
			$splitter(null); // single EOF, injected by the driver, not the blob
			$pdo->commit();
		} catch( Throwable $e ) {
			if( $pdo->inTransaction() ) $pdo->rollBack();
			throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
		}
		return $inserter->stats();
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
