<?php

/**
 * Streaming sink that writes parsed TOGETLTSV rows directly into the statement
 * table. Used as the row sink for S46_C15004_TOGETLTSVParser, so rows never
 * accumulate in memory. Idempotent via INSERT OR IGNORE on the 5-tuple PK.
 *
 * Owns the per-stream counters; the Importer drives the transaction.
 */
class S46_C15004_StatementSink
{
	private $insert;
	private $rows = 0;
	private $skipped = 0;

	public function __construct( PDO $pdo ) {
		$this->insert = $pdo->prepare(
			'INSERT OR IGNORE INTO statement'
			.' (source, location, subject, predicate, object)'
			.' VALUES (?, ?, ?, ?, ?)'
		);
	}

	/** @return callable row sink suitable for S46_C15004_TOGETLTSVParser. */
	public function asRowSink() {
		return function( array $row ) { $this->consume($row); };
	}

	/** Insert one five-element row; count it as inserted or duplicate-skipped. */
	public function consume( array $row ) {
		$this->insert->execute($row);
		if( $this->insert->rowCount() > 0 ) $this->rows++;
		else $this->skipped++;
	}

	/** @return array{rows:int,skipped:int} */
	public function stats() {
		return ['rows'=>$this->rows, 'skipped'=>$this->skipped];
	}
}
