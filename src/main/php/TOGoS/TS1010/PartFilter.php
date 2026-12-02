<?php

/**
 * Query-string filters for part listings, Phrebar-CRUD-service style:
 * `field:op=value` parameters, ANDed together, absent = no constraint
 * (so an unfiltered list is the same code path as "everything").
 *
 * Current vocabulary:
 *   type=<term>                    subjects with this rdf:type; <term> is a
 *                                  full URI or one of the display namespaces
 *                                  (3dparts:, general:, togetl:, rdf:, rdfs:)
 *   anyText:containsWords=<words>  every whitespace-separated word must
 *                                  appear (case-insensitively) in the
 *                                  human-readable text of at least one of
 *                                  the subject's statement objects -- which
 *                                  includes descriptions, keywords,
 *                                  comments, filenames in links, ...
 *
 * Unknown `foo:bar` params are rejected rather than ignored: silently
 * dropping a typo'd filter would return an unfiltered list that *looks*
 * like a search result. New filters are added by extending KNOWN_KEYS,
 * parse(), and constraints(); exact encoding may be standardized later
 * (architect) -- the shape, not the spellings, is the contract.
 *
 * @see TOGoS_TS1010_PageAction_ShowPartsPage for the sole caller so far.
 */
class TOGoS_TS1010_PartFilter
{
	private static $aliases = [
		'3dparts:' => TOGoS_TS1010_Parts::PARTS,
		'general:' => TOGoS_TS1010_Parts::GENERAL,
		'togetl:' => TOGoS_TS1010_Parts::TOGETL,
		'rdf:' => 'http://www.w3.org/1999-02-22-rdf-syntax-ns#',
		'rdfs:' => 'http://www.w3.org/2000/01/rdf-schema#',
	];

	private static $knownKeys = ['type', 'anyText:containsWords'];

	/** @var string|null raw type term */
	private $typeTerm;
	/** @var string|null eagerly-expanded type URI (bad terms throw at parse) */
	private $typeUri;
	/** @var string[] lowercased, whitespace-split search words */
	private $words = [];

	/**
	 * @throws TOGoS_TS1010_BadRequestException on malformed input.
	 */
	public static function fromParams( array $params ) {
		$f = new self();
		foreach( $params as $key => $value ) {
			if( !in_array($key, self::$knownKeys, true) ) {
				if( strpos($key, ':') !== false ) {
					throw new TOGoS_TS1010_BadRequestException(
						"Unknown filter '{$key}'; supported: ".implode(', ', self::$knownKeys));
				}
				continue; // non-filter params (basePath, etc.) are none of our business
			}
			if( !is_string($value) ) {
				throw new TOGoS_TS1010_BadRequestException("Filter '{$key}' must be a single value");
			}
			if( $key === 'type' ) {
				$f->typeTerm = trim($value) !== '' ? trim($value) : null;
				$f->typeUri = $f->typeTerm === null ? null : self::expandTypeTerm($f->typeTerm);
			} else {
				$words = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
				$f->words = array_map('strtolower', $words);
			}
		}
		return $f;
	}

	/** @return bool whether any constraint deviates the list from "all parts". */
	public function isFiltered() {
		return $this->words !== [] || $this->typeTerm !== null;
	}

	/** @return string[] the active search words, for UI echo. */
	public function words() { return $this->words; }

	/** @return string|null the raw type term as submitted, for form refill. */
	public function typeTerm() { return $this->typeTerm; }

	public function typeLabel( TOGoS_TS1010_PageUtil $pu ) {
		return $pu->shortUri($this->typeUri());
	}

	/** The rdf:type URI constraining subjects (default: all 3D parts). */
	public function typeUri() {
		return $this->typeUri ?? TOGoS_TS1010_Parts::TYPE_PART;
	}

	/** @throws TOGoS_TS1010_BadRequestException on unresolvable terms. */
	private static function expandTypeTerm( $term ) {
		foreach( self::$aliases as $alias => $ns ) {
			if( strpos($term, $alias) === 0 ) return $ns.substr($term, strlen($alias));
		}
		if( preg_match('#^(https?://|urn:|tag:)#', $term) ) return $term;
		throw new TOGoS_TS1010_BadRequestException(
			"Type '{$term}' is not a URI or alias (".implode(', ', array_keys(self::$aliases)).')');
	}

	/**
	 * @return array{0:string,1:string[]} a SELECT subject ... fragment
	 *   combining all constraints with AND (via IN-intersection).
	 */
	public function subjectsSql() {
		// DISTINCT on the outer query: without it, each matching statement
		// row re-yields its subject, duplicating cards per predicate count.
		$sql = 'SELECT DISTINCT subject FROM statement WHERE subject IN ('
			.'SELECT DISTINCT subject FROM statement WHERE predicate = ? AND object = ?)';
		$params = [TOGoS_TS1010_Parts::RDF_TYPE, $this->typeUri()];
		foreach( $this->words as $word ) {
			$like = '%'.addcslashes($word, '%_\\').'%';
			$sql .= ' AND subject IN ('
				.'SELECT DISTINCT subject FROM statement'
				." WHERE togetltext(object) LIKE ? ESCAPE '\\')";
			$params[] = $like;
		}
		return [$sql, $params];
	}

	/** Human summary for the page header, e.g. matching the query string. */
	public function describe() {
		$bits = [];
		if( $this->typeTerm !== null ) $bits[] = 'type='.$this->typeTerm;
		if( $this->words ) $bits[] = 'anyText:containsWords='.implode(' ', $this->words);
		return implode(' & ', $bits);
	}
}
