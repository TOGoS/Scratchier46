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

	/** Concatenated inline rendering of a node's children (block children like
	 *  Items are the caller's structural concern, not inline's). */
	private static function inline( array $node ) {
		$out = '';
		foreach( $node['children'] ?? [] as $child ) {
			if( ( $child['classRef'] ?? '' ) === S46_C15005_Doc_Nodetypes::ITEM ) continue;
			$out .= self::inlineChild( $child );
		}
		return $out;
	}

	/**
	 * One inline child. CodeSpan always re-emits as ~t~ (the =t= spelling
	 * canonicalizes; ~ parses back identically, so the fixpoint holds).
	 * Unknown inline types unwrap to their content rather than vanishing.
	 */
	private static function inlineChild( array $child ) {
		$classRef = $child['classRef'] ?? '';
		if( $classRef === S46_C15005_Doc_Nodetypes::TEXT ) return $child['text'] ?? '';
		$body = self::inline( $child );
		if( $body === '' ) return '';
		switch( $classRef ) {
			case S46_C15005_Doc_Nodetypes::STRONG: return '*' . $body . '*';
			case S46_C15005_Doc_Nodetypes::EMPHASIS: return '/' . $body . '/';
			case S46_C15005_Doc_Nodetypes::UNDERLINE: return '_' . $body . '_';
			case S46_C15005_Doc_Nodetypes::STRIKE_THROUGH: return '+' . $body . '+';
			case S46_C15005_Doc_Nodetypes::CODE_SPAN: return '~' . $body . '~';
			case S46_C15005_Doc_Nodetypes::LINK:
				$url = $child['url'] ?? '';
				return $body === $url ? '[[' . $url . ']]' : '[[' . $url . '][' . $body . ']]';
			case S46_C15005_Doc_Nodetypes::IMAGE:
				$url = $child['url'] ?? '';
				return $body === $url ? '![[' . $url . ']]' : '![[' . $url . '][' . $body . ']]';
			default: return $body;
		}
	}

	private function __construct() {} // static-only
}
