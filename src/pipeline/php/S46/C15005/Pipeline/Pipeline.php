<?php

/**
 * Format-to-format conversion facade — the one place that knows both the
 * parsers and the emitters (which never reference each other).
 *
 * A "format" here is anything with a parse and/or emit callable registered
 * below; 'json' is special: it is the tree's own serialization, so it acts
 * as LOSSLESS transport between formats (org->json->md == org->md).
 *
 * Same-format conversion is the canonicalizing no-op: idempotent
 * projection onto canonical text (parse->emit), which is what a
 * validation/normalization hook in a larger pipeline wants. (The
 * architect's html->html use case will light up when Parser_Html lands;
 * the registry is the only place that needs to change.)
 *
 * All entry points accept Nife_Blob sources; blob() hands back a
 * push-sink-compatible Nife_Blob for chaining.
 */
class S46_C15005_Pipeline_Pipeline
{
	/**
	 * @return array format => {parse: callable(blob, ref): tree|null,
	 *                emit: callable(tree): string}  (null = not yet implemented)
	 */
	private static function registry() {
		static $built = null;
		if( $built !== null ) return $built;
		$built = [
			'org' => [
				// Pipeline output is the ASSOCIATED tree (affiliated
				// directives + Metadata wrapper); Parser_Org::parseBlob
				// alone stays syntax-honest for tree-level tests.
				'parse' => function ( $blob, $ref ) {
					return S46_C15005_Parser_OrgTransform::associate(
						S46_C15005_Parser_Org::parseBlob( $blob, $ref ) );
				},
				'emit' => [ 'S46_C15005_Emitter_Org', 'emit' ],
			],
			'md' => [
				'parse' => [ 'S46_C15005_Parser_Md', 'parseBlob' ],
				'emit' => [ 'S46_C15005_Emitter_Md', 'emit' ],
			],
			'html' => [
				'parse' => null, // Parser_Html is the next milestone
				'emit' => [ 'S46_C15005_Emitter_Html', 'emit' ],
			],
			'json' => [
				'parse' => function ( $blob, $ref ) {
					try {
						return S46_C15005_Common_JSON::parse( (string)$blob );
					} catch( Throwable $e ) { // garbage input speaks Pipeline_Exception too
						throw new S46_C15005_Pipeline_Exception(
							"Pipeline cannot parse 'json': ".$e->getMessage(), 0, $e );
					}
				},
				'emit' => function ( $tree ) {
					return (string)S46_C15005_Common_JSON::blob( $tree );
				},
			],
		];
		return $built;
	}

	/** @return string[] known format names, sorted. */
	public static function formats() {
		$f = array_keys( self::registry() );
		sort( $f );
		return $f;
	}

	public static function canParse( $format ) {
		return isset( self::registry()[$format]['parse'] );
	}

	public static function canEmit( $format ) {
		return isset( self::registry()[$format]['emit'] );
	}

	/** @return array the Document tree parsed from $source. */
	public static function tree( Nife_Blob $source, $sourceRef, $from ) {
		$parse = self::registry()[$from]['parse'] ?? null;
		if( $parse === null ) {
			throw new S46_C15005_Pipeline_Exception(
				"Pipeline cannot parse '$from' (known formats: " . implode( ', ', self::formats() ) . ')' );
		}
		return call_user_func( $parse, $source, $sourceRef );
	}

	/** @return string $tree rendered in format $to. */
	public static function text( array $tree, $to ) {
		$emit = self::registry()[$to]['emit'] ?? null;
		if( $emit === null ) {
			throw new S46_C15005_Pipeline_Exception(
				"Pipeline cannot emit '$to' (known formats: " . implode( ', ', self::formats() ) . ')' );
		}
		return call_user_func( $emit, $tree );
	}

	public static function convert( Nife_Blob $source, $sourceRef, $from, $to ) {
		return self::text( self::tree( $source, $sourceRef, $from ), $to );
	}

	/**
	 * Convert, but refuse sources the parsers had to recover from:
	 * parser Warning nodes (see Common_Diagnostics) become a hard error.
	 */
	public static function convertStrict( Nife_Blob $source, $sourceRef, $from, $to ) {
		$tree = self::tree( $source, $sourceRef, $from );
		$warnings = S46_C15005_Common_Diagnostics::collect( $tree );
		if( $warnings !== [] ) {
			throw new S46_C15005_Pipeline_Exception(
				count( $warnings )." parse warning(s):\n"
				. S46_C15005_Common_Diagnostics::summarize( $warnings ) );
		}
		return self::text( $tree, $to );
	}

	/** @return array parser Warning nodes for this source (empty = clean). */
	public static function warnings( Nife_Blob $source, $sourceRef, $from ) {
		return S46_C15005_Common_Diagnostics::collect( self::tree( $source, $sourceRef, $from ) );
	}

	/**
	 * Push-sink-compatible converted blob; nothing is converted until
	 * writeTo is called (and the echo path stays unbuffered — OutputBlob
	 * specializes for it).
	 */
	public static function blob( Nife_Blob $source, $sourceRef, $from, $to ) {
		return new Nife_OutputBlob( function() use ( $source, $sourceRef, $from, $to ) {
			echo self::convert( $source, $sourceRef, $from, $to );
		} );
	}

	/** @return string|null format for a filename/path by extension, or null. */
	public static function guessFormat( $filenameOrPath ) {
		$ext = strtolower( pathinfo( $filenameOrPath, PATHINFO_EXTENSION ) );
		$map = [ 'org' => 'org', 'md' => 'md', 'markdown' => 'md',
			'html' => 'html', 'htm' => 'html', 'json' => 'json' ];
		return $map[$ext] ?? null;
	}

	/**
	 * File-to-file conversion (the shape a calling app reaches for most):
	 * reads $srcPath, writes $dstPath, returns the converted text.
	 * $from defaults to the source extension's format.
	 */
	public static function convertPath( $srcPath, $dstPath, $from = null ) {
		$from = $from ?? self::guessFormat( $srcPath );
		$to = self::guessFormat( $dstPath );
		if( $to === null ) {
			throw new S46_C15005_Pipeline_Exception(
				"Cannot guess output format from '$dstPath' (known: " . implode( ', ', self::formats() ) . ')' );
		}
		$text = self::convert( new Nife_FileBlob( $srcPath ), $srcPath, $from, $to );
		file_put_contents( $dstPath, $text );
		return $text;
	}

	private function __construct() {} // static-only
}
