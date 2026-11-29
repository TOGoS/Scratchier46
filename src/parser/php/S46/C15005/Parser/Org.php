<?php

/**
 * Simplified org-mode parser: consumes {sourceLocation, text} line tokens
 * (as produced by S46_C15005_Common_LineSplitter) and emits events
 * (S46_C15005_Common_Events) building a Document tree. All shared
 * block-assembly bookkeeping lives in S46_C15005_Parser_BlockBuilder; this
 * class is just the line classification and the inline hook.
 *
 * v1 grammar (deliberately simplified; see README status):
 *  - "*..****** Title" at column zero opens a Section (nesting by level);
 *    the title is inline-parsed (OrgInline) into a Headline node.
 *  - "- x", "+ x", indented "* x" are Items, nested by indentation; the
 *    marker character is preserved for re-emission.
 *  - Other non-blank lines fold into the innermost open Item, or into a
 *    Paragraph (soft line breaks become single spaces — canonical for the
 *    round-trip fixpoint).
 *  - Blank lines close paragraphs and items.
 *  - TODO keywords, #+ settings, tables and src blocks are carried as
 *    plain text for now; each will get its own node type when handled.
 */
class S46_C15005_Parser_Org extends S46_C15005_Parser_BlockBuilder
{
	private const HEADLINE_RE = '/^(\*{1,6})[ \t]+(.*)$/';
	private const ITEM_RE = '/^([ \t]*)([-+*])[ \t]+(.*)$/';

	protected function dispatchLine( $text, array $loc ) {
		if( preg_match( self::HEADLINE_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishLineContent();
			$this->closeItems();
			$this->openSection( strlen( $m[1][0] ),
				$this->part( $m[2][0], $loc, $m[2][1] ), $loc );
			return false;
		}
		if( $this->isBlank( $text ) ) {
			$this->finishLineContent();
			$this->closeItems();
			return true;
		}
		if( preg_match( self::ITEM_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishParagraph();
			$this->openItem( strlen( $m[1][0] ), $m[2][0],
				$this->part( $m[3][0], $loc, $m[3][1] ), $loc );
			return false;
		}
		$this->contentLine( $text, $loc );
		return false;
	}

	protected function parseInline( $folded, array $regions, $sourceRef ) {
		return S46_C15005_Parser_OrgInline::parse( $folded, $regions, $sourceRef );
	}
}
