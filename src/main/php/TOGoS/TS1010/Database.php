<?php

/**
 * A read-only connection to a SQLite database file.
 *
 * Deliberately dumb: the path arrives fully resolved, via
 * TOGoS_TS1010_Registry::getDatabasePath() (the TOGETL_DB config entry).
 * The connection opens lazily with PRAGMA query_only so pages cannot mutate
 * the database.
 */
class TOGoS_TS1010_Database
{
	protected $path;
	protected $pdo;

	/** @param string $path path to the database file. */
	public function __construct( $path ) {
		$this->path = $path;
	}

	/** @return string the path this database was constructed with. */
	public function path() {
		return $this->path;
	}

	/** @return PDO a read-only connection, created on first use. */
	public function pdo() {
		if( $this->pdo !== null ) return $this->pdo;
		if( !is_file($this->path) ) {
			throw new RuntimeException(
				"Database not found: {$this->path}. Run 'util/load-togetltsv <stream>...' first."
			);
		}
		$pdo = new PDO('sqlite:'.$this->path);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
		$pdo->exec('PRAGMA query_only = ON');
		self::registerSearchFunction($pdo);
		return $this->pdo = $pdo;
	}

	/**
	 * Exposes literal decoding to SQL so search predicates can match what a
	 * human would read (percent-decoded, type/pipeline slots stripped) rather
	 * than the raw data: URI bytes. Also used by tests with their own
	 * connections; idempotent.
	 */
	public static function registerSearchFunction( PDO $pdo ) {
		$pdo->sqliteCreateFunction('togetltext',
			function( $idbRef ) { return strtolower(TOGoS_TS1010_PageUtil::literalText((string)$idbRef)); },
			1);
	}

	public function fetchAll( $sql, array $params = [] ) {
		$st = $this->pdo()->prepare($sql);
		$st->execute($params);
		return $st->fetchAll();
	}
}
