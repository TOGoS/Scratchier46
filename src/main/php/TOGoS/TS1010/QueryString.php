<?php

/**
 * Query-string parsing primitives, deliberately separate from Request:
 * Nife's request interface only offers getUri(), and different consumers
 * legitimately want different interpretations (single-valued maps, ordered
 * pair lists, later multi-value OR semantics). PHP's own parse_str()/$_GET
 * mangle key characters our filter grammar needs ('.' becomes '_'), so we
 * own this.
 *
 * parsePairs() is the raw layer: split on '&', each pair split at the first
 * LITERAL '=' (a '%3D' stays inside the key), then urldecode both sides with
 * '+' meaning space. No dedup, no validation, no key renaming.
 *
 * pairsToParams() folds pairs into the common name=>value map: a key seen
 * once holds a string; seen again it holds a LIST of all values in order --
 * so consumers that only accept single values can reject duplicates with an
 * is_string() check rather than silently taking one.
 */
class TOGoS_TS1010_QueryString
{
	/**
	 * @return array[] ordered list of [string $key, string $value]
	 */
	public static function parsePairs( $queryString ) {
		$pairs = [];
		if( $queryString === null || $queryString === '' ) return $pairs;
		foreach( explode('&', $queryString) as $segment ) {
			if( $segment === '' ) continue;
			$eq = strpos($segment, '=');
			if( $eq === false ) {
				$key = $segment; $value = '';
			} else {
				$key = substr($segment, 0, $eq);
				$value = substr($segment, $eq + 1);
			}
			$pairs[] = [self::decode($key), self::decode($value)];
		}
		return $pairs;
	}

	/** @return array name => string (one value) or string[] (repeated) */
	public static function pairsToParams( array $pairs ) {
		$params = [];
		foreach( $pairs as $pair ) {
			list($key, $value) = $pair;
			if( $key === '' ) continue;
			if( !array_key_exists($key, $params) ) { $params[$key] = $value; }
			elseif( is_array($params[$key]) ) { $params[$key][] = $value; }
			else { $params[$key] = [$params[$key], $value]; }
		}
		return $params;
	}

	/** Convenience: the whole map from a raw query string. */
	public static function parse( $queryString ) {
		return self::pairsToParams(self::parsePairs($queryString));
	}

	private static function decode( $raw ) {
		return urldecode($raw); // urldecode already treats '+' as space
	}
}
