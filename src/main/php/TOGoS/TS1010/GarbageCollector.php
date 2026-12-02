<?php

/**
 * Import hygiene: source-file entity bookkeeping.
 *
 * Streams produced by TOGETL declare which source-file ENTITY each import
 * revises (`togetl:sourceFile` -> e.g. togetl:source:3DPrintingData). That
 * makes "updated document" queries possible without any load-metadata table:
 * an entity with more than one source in the DB is an un-garbage-collected
 * update.
 *
 * "Newest" is decided by MIN(rowid) (insertion order), which is valid under
 * this importer's append-only behavior; a future loadedAt timestamp would
 * replace it (see TODO.org). All methods take the PDO explicitly (like
 * importBlob) so tests can drive them against in-memory databases.
 */
class TOGoS_TS1010_GarbageCollector extends TOGoS_TS1010_Component
{
	public const SOURCE_FILE = 'tag:nuke24.net,2026-11:togetl:sourceFile';

	/** @return string[] entities the given import sources declare. */
	public function entitiesOf( PDO $pdo, array $sources ) {
		if( !$sources ) return [];
		return $this->column($pdo,
			"SELECT DISTINCT object FROM statement"
			." WHERE predicate = ? AND source IN (".$this->in($sources).")",
			array_merge([self::SOURCE_FILE], $sources), 'object'
		);
	}

	/** @return string[] loaded sources that declare no entity at all. */
	public function sourcesWithoutIdentity( PDO $pdo, array $sources = null ) {
		$sql = "SELECT DISTINCT source FROM statement WHERE source NOT IN ("
			."SELECT DISTINCT source FROM statement WHERE predicate = ?)";
		$params = [self::SOURCE_FILE];
		if( $sources !== null ) {
			if( !$sources ) return [];
			$sql .= " AND source IN (".$this->in($sources).")";
			$params = array_merge($params, $sources);
		}
		return $this->column($pdo, $sql, $params, 'source');
	}

	/**
	 * @return array[] per entity with rival imports: ['entity'=>, 'keep'=>,
	 *   'drop'=>[]]; sources carrying no entity are never grouped.
	 *   "keep" is the newest by MIN(rowid).
	 */
	public function staleGroups( PDO $pdo ) {
		$byEntity = [];
		$st = $pdo->prepare(
			'SELECT object AS entity, source, MIN(rowid) AS firstSeen'
			." FROM statement WHERE predicate = ? GROUP BY object, source"
			.' ORDER BY firstSeen');
		$st->execute([self::SOURCE_FILE]);
		foreach( $st as $row ) $byEntity[$row['entity']][] = $row;
		$groups = [];
		foreach( $byEntity as $entity => $rows ) {
			if( count($rows) < 2 ) continue;
			// ORDER BY firstSeen: last is newest.
			$keep = $rows[count($rows) - 1]['source'];
			$drop = [];
			for( $i = 0; $i < count($rows) - 1; ++$i ) $drop[] = $rows[$i]['source'];
			$groups[] = ['entity'=>$entity, 'keep'=>$keep, 'drop'=>$drop];
		}
		return $groups;
	}

	/**
	 * Supersede pass for a just-completed load: drop every OTHER source that
	 * claims any entity the new sources claim. Run inside the load's
	 * transaction (importFiles' $beforeCommit hook) for atomicity.
	 *
	 * "Other" is by IDENTITY, not arrival: the $loadedSources always survive;
	 * rowid order plays no role here (it's only staleGroups()' repair guess).
	 * @return array with 'entities', 'dropped' (source list)
	 */
	public function supersedeFor( PDO $pdo, array $loadedSources ) {
		$entities = $this->entitiesOf($pdo, $loadedSources);
		$dropped = [];
		foreach( $entities as $entity ) {
			$st = $pdo->prepare(
				'SELECT DISTINCT source FROM statement'
				.' WHERE predicate = ? AND object = ? AND source NOT IN ('
				.$this->in($loadedSources).')');
			$st->execute(array_merge([self::SOURCE_FILE, $entity], $loadedSources));
			$rivals = array_column($st->fetchAll(), 'source');
			$dropped = array_merge($dropped, $rivals);
		}
		$this->dropSources($pdo, $dropped);
		return ['entities'=>count($entities), 'dropped'=>array_values(array_unique($dropped))];
	}

	/** Delete all statements of the given sources; @return int sources handled. */
	public function dropSources( PDO $pdo, array $sources ) {
		$st = $pdo->prepare('DELETE FROM statement WHERE source = ?');
		foreach( array_unique($sources) as $source ) $st->execute([$source]);
		return count(array_unique($sources));
	}

	/**
	 * Resolve a user-supplied reference (for repair tools that must pick a
	 * keeper without loading anything) to exactly one import source:
	 * the full source URI, or a document URI (the subject of its entity
	 * statement), or a unique suffix of the stored expanded URI (e.g.
	 * 'togetl:document-import:ABCD1234' for the full tag URI).
	 * @return string the matched source
	 * @throws RuntimeException when zero or multiple sources match.
	 */
	public function resolveSource( PDO $pdo, $ref ) {
		$found = $this->column($pdo, 'SELECT DISTINCT source FROM statement WHERE source = ?',
			[$ref], 'source');
		if( !$found ) { // a document URI: the import node that declared it
			$found = $this->column($pdo,
				'SELECT DISTINCT source FROM statement WHERE subject = ? AND predicate = ?',
				[$ref, self::SOURCE_FILE], 'source');
		}
		if( !$found && $ref !== '' ) {
			$found = $this->column($pdo,
				"SELECT DISTINCT source FROM statement WHERE source LIKE ?",
				['%:'.$ref], 'source');
		}
		if( count($found) === 1 ) return $found[0];
		if( count($found) > 1 ) {
			throw new RuntimeException("ambiguous reference '$ref' matches: ".implode(', ', $found));
		}
		throw new RuntimeException("no import matches '$ref'");
	}

	private function in( array $values ) {
		return implode(',', array_fill(0, count($values), '?'));
	}

	/**
	 * Single-column query helper; always prepares on the CALLER's connection
	 * ($pdo param), never the registry's read-only one: gc statements run
	 * inside load transactions on the write connection.
	 */
	private function column( PDO $pdo, $sql, array $params, $name ) {
		$st = $pdo->prepare($sql);
		$st->execute($params);
		return array_column($st->fetchAll(), $name);
	}
}
