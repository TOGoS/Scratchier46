<?php

/**
 * Simplified org emitter: Document tree -> canonical org text.
 *
 * Canonical layout (chosen so that parse(emit(parse(x))) is a fixpoint):
 *  - top-level blocks (Sections, Paragraphs, Items) separated by one blank
 *    line, text ends with a final newline;
 *  - inside a Section: headline line, blank, then member blocks;
 *  - Items: marker preserved, two-space indent per nesting level, nested
 *    items on the next line without a blank separator;
 *  - inline: Text children concatenated verbatim (v1 has no other inline
 *    types; when emphasis arrives it maps here too).
 *
 * Emits to a string via a line-sink internally; if unbounded streaming ever
 * matters, expose the callback form.
 */
class S46_C15005_Emitter_Org
{
	/** @return string org text for the given Document node array. */
	public static function emit( array $document ) {
		$blocks = [];
		foreach( $document['children'] as $child ) {
			$block = self::block( $child, 0 );
			if( $block !== null ) $blocks[] = $block;
		}
		return $blocks === [] ? '' : implode( "\n\n", $blocks )."\n";
	}

	/** Render one block-level node, or null if it renders to nothing. */
	private static function block( array $node, $depth ) {
		switch( $node['classRef'] ) {
			case S46_C15005_Doc_Nodetypes::SECTION:
				$parts = [];
				foreach( $node['children'] as $child ) {
					if( $child['classRef'] === S46_C15005_Doc_Nodetypes::HEADLINE ) {
						$parts[] = str_repeat( '*', (int)($child['level'] ?? 1) )
							.' '.self::inline( $child );
					} else {
						$block = self::block( $child, 0 );
						if( $block !== null ) $parts[] = $block;
					}
				}
				return $parts === [] ? null : implode( "\n\n", $parts );
			case S46_C15005_Doc_Nodetypes::PARAGRAPH:
				$text = self::inline( $node );
				return $text === '' ? null : $text;
			case S46_C15005_Doc_Nodetypes::ITEM:
				$indent = str_repeat( '  ', $depth );
				$lines = [ $indent.( $node['marker'] ?? '-' ).' '.self::inline( $node ) ];
				foreach( $node['children'] as $child ) {
					if( $child['classRef'] === S46_C15005_Doc_Nodetypes::ITEM ) {
						$lines[] = self::block( $child, $depth + 1 );
					}
				}
				return implode( "\n", $lines );
			default: // Generic/unknown: fall back to whatever inline it has.
				$text = self::inline( $node );
				return $text === '' ? null : $text;
		}
	}

	/** Concatenated text of a node's direct Text children. */
	private static function inline( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( $child['classRef'] === S46_C15005_Doc_Nodetypes::TEXT ) $out .= $child['text'];
		}
		return $out;
	}

	private function __construct() {} // static-only
}
