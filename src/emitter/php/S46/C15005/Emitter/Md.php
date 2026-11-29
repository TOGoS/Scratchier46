<?php

/**
 * Node tree -> canonical markdown (see MdTest for the emitted forms).
 *
 * Same canonicalization philosophy as the org emitter: one blank line
 * between blocks, list markers preserved, two-space nesting indent,
 * always-labeled links ([u](u) when the label is the url -- stable across
 * reparse), CodeBlock fences keep the recorded language and interior lines
 * verbatim.
 */
class S46_C15005_Emitter_Md
{
	public static function emit( array $root ) {
		$blocks = [];
		foreach( $root['children'] ?? [] as $child ) {
			$block = self::block( $child, 0 );
			if( $block !== null && $block !== '' ) $blocks[] = $block;
		}
		return $blocks === [] ? '' : implode( "\n\n", $blocks )."\n";
	}

	private static function block( array $node, $depth ) {
		switch( $node['classRef'] ?? '' ) {
			case S46_C15005_Common_Nodetypes::SECTION:
				$parts = [];
				foreach( $node['children'] ?? [] as $child ) {
					if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::HEADLINE ) {
						$parts[] = str_repeat( '#', max( 1, min( 6, (int)( $child['level'] ?? 1 ) ) ) )
							.' '.self::inline( $child );
					} else {
						$block = self::block( $child, 0 );
						if( $block !== null && $block !== '' ) $parts[] = $block;
					}
				}
				return $parts === [] ? null : implode( "\n\n", $parts );
			case S46_C15005_Common_Nodetypes::PARAGRAPH:
				$text = self::inline( $node );
				return $text === '' ? null : $text;
			case S46_C15005_Common_Nodetypes::ITEM:
				$indent = str_repeat( '  ', $depth );
				$lines = [ $indent.( $node['marker'] ?? '-' ).' '.self::inline( $node ) ];
				foreach( $node['children'] ?? [] as $child ) {
					if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::ITEM ) {
						$lines[] = self::block( $child, $depth + 1 );
					}
				}
				return implode( "\n", $lines );
			case S46_C15005_Common_Nodetypes::CODE_BLOCK:
				$fence = '```'.( $node['language'] ?? '' )."\n"
					.trim( self::codeText( $node ), "\n" )."\n```";
				return $fence;
			default:
				$text = self::inline( $node );
				return $text === '' ? null : $text;
		}
	}

	private static function codeText( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::TEXT ) $out .= $child['text'];
		}
		return $out;
	}

	private static function inline( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( ( $child['classRef'] ?? '' ) === S46_C15005_Common_Nodetypes::ITEM ) continue;
			$out .= self::inlineChild( $child );
		}
		return $out;
	}

	private static function inlineChild( array $child ) {
		$classRef = $child['classRef'] ?? '';
		if( $classRef === S46_C15005_Common_Nodetypes::TEXT ) return $child['text'] ?? '';
		$body = self::inline( $child );
		$url = $child['url'] ?? '';
		if( $classRef === S46_C15005_Common_Nodetypes::LINK ) return '['.self::labelOrUrl( $body, $url ).']('.$url.')';
		if( $classRef === S46_C15005_Common_Nodetypes::IMAGE ) return '!['.self::labelOrUrl( $body, $url ).']('.$url.')';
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

	private static function labelOrUrl( $body, $url ) {
		return $body === '' ? $url : $body;
	}

	private function __construct() {} // static-only
}
