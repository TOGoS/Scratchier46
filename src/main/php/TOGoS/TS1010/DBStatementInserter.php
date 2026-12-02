<?php

/**
 * Inserts parsed TOGETLTSV rows into the statement table. The terminal stage of
 * the import pipeline (see TOGoS_TS1010_TOGETLTSVImporter); rows stream through
 * rather than accumulating. Idempotent via INSERT OR IGNORE on the 5-tuple PK.
 *
 * Owns the per-stream counters; the Importer drives the transaction.
 */
class TOGoS_TS1010_DBStatementInserter
{
	private $insert;
	private $rows = 0;
	private $skipped = 0;
	private $sources = [];

	public function __construct( PDO $pdo ) {
		$this->insert = $pdo->prepare(
			'INSERT OR IGNORE INTO statement'
			.' (source, location, subject, predicate, object)'
			.' VALUES (?, ?, ?, ?, ?)'
		);
	}

	/** Insert one row; null (end-of-input) is a no-op. */
	public function __invoke( $row ) {
		if( $row === null ) return;
		$this->sources[$row[0]] = true; // seen, whether or not the row was new
		$this->insert->execute($row);
		if( $this->insert->rowCount() > 0 ) $this->rows++;
		else $this->skipped++;
	}

	/** @return array{rows:int,skipped:int} */
	public function stats() {
		return ['rows'=>$this->rows, 'skipped'=>$this->skipped];
	}

	/** @return string[] distinct source values streamed through (insert order). */
	public function sources() {
		return array_keys($this->sources);
	}
}
