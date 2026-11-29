<?php

/**
 * Opens the SQLite database for reading.
 *
 * The DB path is resolved, in order, from: the TOGETL_DB environment
 * variable, config/www.json's db.path, then out/thedb.sqlite3. The
 * connection is opened with PRAGMA query_only so pages cannot mutate it.
 */
class S46_C15004_Database extends S46_C15004_Component
{
	protected $pdo;

	/** @return string absolute path to the database file. */
	public function path() {
		$env = getenv('TOGETL_DB');
		if( $env !== false && $env !== '' ) return $env;
		$configured = $this->registry->getConfig('www/db/path');
		if( $configured ) return $this->registry->rootPath($configured);
		return $this->registry->rootPath('out/thedb.sqlite3');
	}

	/** @return PDO a read-only connection, created on first use. */
	public function pdo() {
		if( $this->pdo !== null ) return $this->pdo;
		$path = $this->path();
		if( !is_file($path) ) {
			throw new RuntimeException(
				"Database not found: {$path}. Run 'util/load-togetltsv <stream>...' first."
			);
		}
		$pdo = new PDO('sqlite:'.$path);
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

	public function fetchOne( $sql, array $params = [] ) {
		$st = $this->pdo()->prepare($sql);
		$st->execute($params);
		$row = $st->fetch();
		return $row === false ? null : $row;
	}

	public function scalar( $sql, array $params = [] ) {
		$st = $this->pdo()->prepare($sql);
		$st->execute($params);
		return $st->fetchColumn();
	}
}
