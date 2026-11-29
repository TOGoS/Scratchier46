<?php

/**
 * JSON view of the document model (org->JSON MVP).
 *
 * Node arrays are designed to be JSON-encodable directly: classRef carries
 * the type, children are always lists (sequential keys -> JSON arrays), and
 * understood properties are plain sibling keys. So there's little to do --
 * wrap the tree in the EarthIT pretty-printing blob (itself a push-sink) and
 * decode back through EarthIT_JSON, which restores plain arrays.
 *
 * If ever a node needs an empty associative map that must serialize as {}
 * rather than [], use EarthIT_JSON's JSON_TYPE marker key; nothing in the
 * core vocabulary needs that today (empty children correctly means []).
 */
class S46_C15005_Doc_Json
{
	/** @return EarthIT_JSON_PrettyPrintedJSONBlob a blob of the document. */
	public static function blob( array $document ) {
		return new EarthIT_JSON_PrettyPrintedJSONBlob( $document );
	}

	/** @return array the document tree from a JSON blob/string (throws on garbage). */
	public static function parse( $jsonThing ) {
		$decoded = EarthIT_JSON::decode( $jsonThing );
		if( !is_array( $decoded ) ) {
			throw new RuntimeException( 'Doc_Json: decoded value is not an object/array' );
		}
		return $decoded;
	}
}
