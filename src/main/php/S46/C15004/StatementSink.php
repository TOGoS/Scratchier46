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

	/**
	 * Consume one row, or null for end-of-input (a no-op here; the Importer owns
	 * the transaction). Invokable so it can be handed straight to a downstream
	 * stage's constructor.
	 * @param array|null $row five-element row, or null at EOF.
	 */
	public function __invoke( $row ) {
		if( $row === null ) return;
		$this->insert->execute($row);
		if( $this->insert->rowCount() > 0 ) $this->rows++;
		else $this->skipped++;
	}

	/** @return array{rows:int,skipped:int} */
	public function stats() {
		return ['rows'=>$this->rows, 'skipped'=>$this->skipped];
	}
}
