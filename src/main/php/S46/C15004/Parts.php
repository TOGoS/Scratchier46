<?php

/**
 * URI vocabulary and presentation helpers for the 3D-parts views.
 *
 * Self-contained to that feature (see PageAction/ShowPartPage and ShowPartsPage)
 * so it can be removed alongside them. Knows nothing about the framework beyond
 * taking a PageUtil for escaping/linking.
 */
class S46_C15004_Parts
{
	public const GENERAL = 'tag:nuke24.net,2026-11:general:';
	public const PARTS = 'tag:nuke24.net,2026-11:3dparts:';
	public const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
	public const RDFS_COMMENT = 'http://www.w3.org/2000/01/rdf-schema#comment';

	public const TYPE_PART = self::PARTS . 'Part';

	// Predicate groups used to build the "nice" part view.
	public const NAMES = [ self::GENERAL.'name', self::GENERAL.'title' ];
	public const SUMMARY = [ self::GENERAL.'shortDescription' ];
	public const TEXT = [ self::RDFS_COMMENT ];
	public const IMAGES = [ self::PARTS.'openscadRendering', self::GENERAL.'image', self::GENERAL.'photo' ];
	public const DOWNLOADS = [ self::PARTS.'stlFile', self::PARTS.'csgFile', self::PARTS.'openscadDesign', self::GENERAL.'file' ];
	public const LINKS = [
		self::GENERAL.'isDocumentedBy', self::GENERAL.'source', self::GENERAL.'mirror',
		self::GENERAL.'demo', self::GENERAL.'projectHomepage',
	];

	/**
	 * Group statement rows by predicate into predicate => [object, ...].
	 * @param array[] $rows each with 'predicate' and 'object' keys
	 * @return array<string,string[]>
	 */
	public static function groupByPredicate( array $rows ) {
		$byPred = [];
		foreach( $rows as $row ) $byPred[$row['predicate']][] = $row['object'];
		return $byPred;
	}

	public static function isPart( array $byPred ) {
		return isset($byPred[self::RDF_TYPE]) && in_array(self::TYPE_PART, $byPred[self::RDF_TYPE], true);
	}

	/** First non-empty decoded literal among the given predicates, or null. */
	public static function firstText( array $byPred, array $predicates ) {
		foreach( $predicates as $p ) {
			if( empty($byPred[$p]) ) continue;
			$text = self::literalText($byPred[$p][0]);
			if( $text !== '' ) return $text;
		}
		return null;
	}

	/** Decoded text list for the given predicates (skipping $exclude, e.g. the heading). */
	public static function texts( array $byPred, array $predicates, $exclude = null ) {
		$out = [];
		foreach( $predicates as $p ) {
			foreach( $byPred[$p] ?? [] as $object ) {
				$text = self::literalText($object);
				if( $text !== '' && $text !== $exclude ) $out[] = $text;
			}
		}
		return $out;
	}

	/** Absolute http(s) URLs for the given predicates, as ['url','name'] pairs. */
	public static function files( array $byPred, array $predicates ) {
		$out = [];
		foreach( $predicates as $p ) {
			foreach( $byPred[$p] ?? [] as $object ) {
				if( self::isHttp($object) ) $out[] = ['url' => $object, 'name' => self::filename($object)];
			}
		}
		return $out;
	}

	/** First image URL among a set of predicates, for thumbnail listings. */
	public static function firstImage( array $byPred, array $predicates ) {
		$files = self::files($byPred, $predicates);
		return $files ? $files[0]['url'] : null;
	}

	/** Render an object cell: http -> direct file/link, data: -> text, else subject link. */
	public static function objectHtml( S46_C15004_PageUtil $pu, $object ) {
		if( self::isHttp($object) ) {
			$label = self::filename($object);
			return '<a class="file" href="'.$pu->e($object).'" rel="noopener">'.$pu->e($label).'</a>';
		}
		return $pu->refLink($object);
	}

	/** Decode a data: literal (percent-encoded, optional |datatype suffix) to text. */
	public static function literalText( $object ) {
		if( strpos($object, 'data:') !== 0 ) return $object;
		$rest = substr($object, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma !== false ) $rest = substr($rest, $comma + 1);
		$bar = strpos($rest, '|');
		if( $bar !== false ) $rest = substr($rest, 0, $bar);
		return rawurldecode($rest);
	}

	public static function isHttp( $url ) {
		return strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0;
	}

	/** Last path segment (the file name) of a URL, falling back to the whole string. */
	public static function filename( $url ) {
		$path = parse_url($url, PHP_URL_PATH);
		$name = $path ? basename($path) : '';
		return $name !== '' ? $name : $url;
	}

	/** Sort key for part subjects like urn:oid:...265.<n>: numeric, else the raw IRI. */
	public static function sortKey( $uri ) {
		if( preg_match('/(\d+)$/', $uri, $m) ) return [(int)$m[1], $uri];
		return [PHP_INT_MAX, $uri];
	}

	/** Short human label for a subject IRI: trailing number if any, else shortened IRI. */
	public static function shortLabel( S46_C15004_PageUtil $pu, $uri ) {
		return preg_match('/(\d+)$/', $uri, $m) ? '#'.$m[1] : $pu->shortUri($uri);
	}
}
