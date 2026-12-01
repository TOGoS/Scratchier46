<?php

/**
 * A read-only connection to a SQLite database file.
 *
 * Deliberately dumb: the path arrives fully resolved from
 * TOGoS_TS1010_Registry (see its constructor/withDbPath()/databasePath()).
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
		return $this->pdo = $pdo;
	}

	public function fetchAll( $sql, array $params = [] ) {
		$st = $this->pdo()->prepare($sql);
		$st->execute($params);
		return $st->fetchAll();
	}
}
