<?php

/**
 * Node tree -> canonical markdown (see MdTest for the emitted forms).
 *
 * Canonicalization notes: one blank line between blocks; list markers
 * preserved with two-space nesting indent; block children of Items are
 * indented continuation lines (a CodeBlock in an Item must STAY a fence —
 * Nodetypes::isInline is the filter, never an "except Item" blacklist);
 * fence character/length are chosen so interior fence-looking lines can't
 * terminate early (~~~ when content holds ```) and interior text is emitted
 * verbatim (no trimming — "```\nx\n\n```" must reparse identically); links
 * keep empty labels ([](u)) since the parser accepts them.
 */
class S46_C15005_Emitter_Md
{
	public static function emit( array $root ) {
		$blocks = [];
		foreach( $root['children'] ?? [] as $child ) {
			$block = self::block( $child, 0 );
			if( $block !== null ) $blocks[] = $block;
		}
		return $blocks === [] ? '' : implode( "\n\n", $blocks )."\n";
	}

	private static function block( array $node, $depth ) {
		// Warnings are tree annotations, not content (see Emitter_Org).
		if( ( $node['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::WARNING ) return null;
		// Affiliated directives glue to the body without a blank line
		// (see Emitter_Org::block).
		$body = self::blockBody( $node, $depth );
		$lines = [];
		foreach( $node['affiliated'] ?? [] as $d ) $lines[] = self::directiveLine( $d );
		if( $body !== null && $body !== '' ) $lines[] = $body;
		foreach( $node['affiliatedAfter'] ?? [] as $d ) $lines[] = self::directiveLine( $d );
		return $lines === [] ? null : implode( "\n", $lines );
	}

	private static function directiveLine( array $node ) {
		return '#+'.$node['keyword'].( isset( $node['value'] ) ? ': '.$node['value'] : '' );
	}

	/** See Emitter_Org::metadataLines — identical wrapper rendering. */
	private static function metadataLines( array $node ) {
		if( ( $node['flavor'] ?? '' ) === 'propertiesDrawer' ) {
			$lines = [ $node['open'] ?? ':PROPERTIES:' ];
			foreach( $node['children'] ?? [] as $p ) {
				$value = $p['value'] ?? '';
				$lines[] = ':'.$p['key'].( $value === '' ? ':' : ': '.$value );
			}
			$lines[] = $node['close'] ?? ':END:';
			return implode( "\n", $lines );
		}
		$lines = [];
		foreach( $node['children'] ?? [] as $d ) $lines[] = self::directiveLine( $d );
		return $lines === [] ? null : implode( "\n", $lines );
	}

	private static function blockBody( array $node, $depth ) {
		switch( $node['classRef'] ?? '' ) {
			case S46_C15005_Common_Nodetypes::SECTION:
				$parts = [];
				foreach( $node['children'] ?? [] as $child ) {
					if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::HEADLINE ) {
						$parts[] = self::headingLine( $child );
					} else {
						$block = self::block( $child, 0 );
						if( $block !== null ) $parts[] = $block;
					}
				}
				return $parts === [] ? null : implode( "\n\n", $parts );
			case S46_C15005_Common_Nodetypes::PARAGRAPH:
				$text = self::inlineLine( $node );
				return $text === '' ? null : $text;
			case S46_C15005_Common_Nodetypes::ITEM:
				$lines = [ str_repeat( '  ', $depth ).( $node['marker'] ?? '-' ).' '.self::inlineLine( $node ) ];
				foreach( $node['children'] ?? [] as $child ) {
					if( S46_C15005_Common_Nodetypes::isInline( $child['classRef'] ?? '' ) ) continue;
					$block = ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::ITEM
						? self::block( $child, $depth + 1 )
						: self::block( $child, 0 );
					if( $block === null ) continue;
					$pad = str_repeat( '  ', $depth + 1 );
					foreach( explode( "\n", $block ) as $l ) $lines[] = $pad.$l;
				}
				return implode( "\n", $lines );
			case S46_C15005_Common_Nodetypes::CODE_BLOCK:
				return self::fence( $node );
			case S46_C15005_Common_Nodetypes::TABLE:
				$lines = [];
				foreach( $node['children'] as $row ) {
					if( ( $row['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::TABLE_SEPARATOR ) {
						$lines[] = $row['text'];
					} else {
						$lines[] = '| '.implode( ' | ', array_map( function ( $c ) {
							return $c['text'];
						}, $row['children'] ?? [] ) ).' |';
					}
				}
				return implode( "\n", $lines );
			// Org-only constructs (possible via cross-format conversion):
			// tables pass through unchanged (org syntax is the corpus habit in
			// md files); comments become HTML comments; #+ lines stay literal.
			// Indented padding when nested in items is fine: the org parser
			// accepts leading whitespace on #+ lines (pickle round 4).
			case S46_C15005_Common_Nodetypes::COMMENT:
				return '<!--'.trim( $node['text'] ).'-->';
			case S46_C15005_Common_Nodetypes::ORG_DIRECTIVE:
				return '#+'.$node['keyword'].( isset( $node['value'] ) ? ': '.$node['value'] : '' );
			case S46_C15005_Common_Nodetypes::METADATA:
				return self::metadataLines( $node );
			case S46_C15005_Common_Nodetypes::ORG_LITERAL:
				$out = $node['open'];
				if( $node['text'] !== '' ) $out .= "\n".$node['text'];
				if( $node['close'] !== '' ) $out .= "\n".$node['close'];
				return $out;
			default:
				$text = self::inlineLine( $node );
				return $text === '' ? null : $text;
		}
	}

	/** Trailing-soft-newline normalization for block assembly: a block-final
	 *  LineBreak must not introduce a blank line (which would close lists or
	 *  violate the single-final-newline canonical form). Pickle round 5 H1. */
	private static function inlineLine( array $node ) {
		return rtrim( self::inline( $node ), "\n" );
	}

	private static function headingLine( array $headline ) {
		$hashes = str_repeat( '#', max( 1, min( 6, (int)( $headline['level'] ?? 1 ) ) ) );
		$title = self::inlineLine( $headline );
		return $title === '' ? $hashes : $hashes.' '.$title; // no trailing space on empty headings
	}

	private static function fence( array $node ) {
		$text = self::codeText( $node );
		$char = preg_match( '/^ {0,3}`{3,}/m', $text ) ? '~' : '`';
		$len = 3;
		if( preg_match_all( '/^ {0,3}('.preg_quote( $char, '/' ).'{3,})/m', $text, $mm ) ) {
			$len = max( array_map( 'strlen', $mm[1] ) ) + 1;
		}
		$open = str_repeat( $char, $len ).( isset( $node['language'] ) ? ' '.$node['language'] : '' );
		return $open."\n".$text."\n".str_repeat( $char, $len );
	}

	private static function codeText( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::TEXT ) $out .= $child['text'];
		}
		return $out;
	}

	/** Render only known-inline children; block children are the caller's job. */
	private static function inline( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( S46_C15005_Common_Nodetypes::isInline( $child['classRef'] ?? '' ) ) {
				$out .= self::inlineChild( $child );
			}
		}
		return $out;
	}

	private static function inlineChild( array $child ) {
		$classRef = $child['classRef'] ?? '';
		if( $classRef === S46_C15005_Common_Nodetypes::TEXT ) return $child['text'] ?? '';
		if( $classRef === S46_C15005_Common_Nodetypes::LINE_BREAK ) return "\\\n";
		$body = self::inline( $child );
		$url = $child['url'] ?? '';
		if( $classRef === S46_C15005_Common_Nodetypes::LINK ) return '['.$body.']('.$url.')';
		if( $classRef === S46_C15005_Common_Nodetypes::IMAGE ) return '!['.$body.']('.$url.')';
		if( $body === '' ) return '';
		switch( $classRef ) {
			case S46_C15005_Common_Nodetypes::STRONG: return '**'.$body.'**';
			case S46_C15005_Common_Nodetypes::EMPHASIS: return '*'.$body.'*';
			case S46_C15005_Common_Nodetypes::UNDERLINE: return '_'.$body.'_'; // degrades to emphasis on reparse
			case S46_C15005_Common_Nodetypes::STRIKE_THROUGH: return '~~'.$body.'~~';
			case S46_C15005_Common_Nodetypes::CODE_SPAN: return '`'.$body.'`';
			default: return $body;
		}
	}

	private function __construct() {} // static-only
}
