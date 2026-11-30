<?php

/**
 * Simplified org-mode parser: consumes {sourceLocation, text} line tokens
 * (as produced by S46_C15005_Common_LineSplitter) and emits events
 * (S46_C15005_Common_Events) building a Document tree. All shared
 * block-assembly bookkeeping lives in S46_C15005_Parser_BlockBuilder; this
 * class is just the line classification and the inline hook.
 *
 * v1 grammar:
 *  - "*..****** Title" at column zero opens a Section (nesting by level);
 *    the title is inline-parsed (OrgInline) into a Headline node.
 *  - "- x", "+ x", indented "* x" are Items, nested by indentation; the
 *    marker character is preserved for re-emission.
 *  - Other non-blank lines fold into the innermost open Item, or into a
 *    Paragraph (soft line breaks become single spaces — canonical for the
 *    round-trip fixpoint; a line-final '\' instead ends the fold segment
 *    and yields a LineBreak inline node, except on headline lines, where
 *    the '\' stays literal text).
 *  - Blank lines close paragraphs and items.
 *  - Lines whose first non-blank char ('|', space or tab) start pipe Tables (rows split on
 *    '|'; separator rows all -/+/ :/space kept verbatim; cells trimmed plain
 *    text). Shared machinery in BlockBuilder (markdown may hold the same).
 *  - "#+begin_X..#+end_X" -> OrgLiteral (verbatim open/interior/close,
 *    case-insensitive); "#+KEY[: value]" (leading whitespace ok) -> OrgDirective
 *    (keyword verbatim;
 *    NAME/TBLNAME/CAPTION/TBLFM association deferred to a transform pass,
 *    see AGENT-DEVLOG); "#..." (not "#+", any indent) -> Comment.
 */
class S46_C15005_Parser_Org extends S46_C15005_Parser_BlockBuilder
{
	private const HEADLINE_RE = '/^(\*{1,6})[ \t]+(.*)$/';
	private const ITEM_RE = '/^([ \t]*)([-+*])[ \t]+(.*)$/';
	// Leading whitespace allowed on all of these, matching org-element's
	// own rules and the real corpus (indented #+ lines exist). '-' in the
	// keyword class is a superset of real org keywords; it keeps garbage
	// like '#+foo-bar:' round-trippable as a directive rather than prose.
	private const BLOCK_BEGIN_RE = '/^[ \t]*#\+begin_([A-Za-z0-9_]+)(?:[ \t]+(.*))?$/i';
	private const BLOCK_END_RE = '/^[ \t]*#\+end_([A-Za-z0-9_]+)[ \t]*$/i';
	private const DIRECTIVE_RE = '/^[ \t]*#\+([A-Za-z0-9_-]+)(?:[ \t]*:[ \t]*(.*))?$/';
	private const COMMENT_RE = '/^[ \t]*#(?!\+)/'; // '#' (not '#+'), any indent

	/** @var array|null open #+begin_X block: {name, open, lines, startLoc, lastLoc} */
	private $block = null;

	protected function dispatchLine( $text, array $loc ) {
		if( $this->block !== null ) return $this->blockLine( $text, $loc );
		if( self::isTableLine( $text ) ) {
			$this->tableLine( $text, $loc );
			return false;
		}
		if( preg_match( self::BLOCK_BEGIN_RE, $text, $m ) ) {
			$this->flushLineAndItems();
			$this->block = [ 'name' => strtolower( $m[1] ), 'open' => $text,
				'lines' => [], 'startLoc' => $loc, 'lastLoc' => $loc ];
			return false;
		}
		if( preg_match( self::DIRECTIVE_RE, $text, $m ) ) {
			$this->flushLineAndItems();
			$directive = [ 'classRef' => S46_C15005_Common_Nodetypes::ORG_DIRECTIVE,
				'keyword' => $m[1], 'sourceLocation' => $loc ];
			if( isset( $m[2] ) && $m[2] !== '' ) $directive['value'] = rtrim( $m[2] );
			$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, $directive );
			return false;
		}
		if( preg_match( self::COMMENT_RE, $text, $cm ) ) {
			$this->flushLineAndItems();
			$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, [
				'classRef' => S46_C15005_Common_Nodetypes::COMMENT,
				'text' => substr( $text, strlen( $cm[0] ) ), // after the '#', indent dropped
				'sourceLocation' => $loc,
			] );
			return false;
		}
		if( preg_match( self::HEADLINE_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishLineContent();
			$this->closeItems();
			$this->openSection( strlen( $m[1][0] ),
				$this->part( $m[2][0], $loc, $m[2][1] ), $loc );
			return false;
		}
		if( $this->isBlank( $text ) ) {
			$this->flushLineAndItems();
			return true;
		}
		if( preg_match( self::ITEM_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishParagraph();
			$this->openItem( strlen( $m[1][0] ), $m[2][0],
				$this->contentPart( $m[3][0], $loc, $m[3][1] ), $loc );
			return false;
		}
		$this->contentLine( $text, $loc );
		return false;
	}

	private function flushLineAndItems() {
		$this->finishLineContent();
		$this->closeItems();
	}

	/** Consume a line while inside a #+begin_X..#+end_X block. */
	private function blockLine( $text, array $loc ) {
		if( preg_match( self::BLOCK_END_RE, $text, $m )
			&& strtolower( $m[1] ) === $this->block['name'] ) {
			$this->emitLiteral( $text, $loc );
			return false;
		}
		$this->block['lines'][] = $text;
		$this->block['lastLoc'] = $loc;
		return false;
	}

	private function emitLiteral( $close, array $endLoc ) {
		$block = $this->block;
		$this->block = null;
		$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, [
			'classRef' => S46_C15005_Common_Nodetypes::ORG_LITERAL,
			'open' => $block['open'],
			'close' => $close,
			'text' => implode( "\n", $block['lines'] ),
			'sourceLocation' => $this->mergeLoc( $block['startLoc'], $endLoc ),
		] );
	}

	protected function finalizeOpenBlocks() {
		if( $this->block !== null ) {
			$this->emitLiteral( '', $this->block['lastLoc'] );
		}
	}

	protected function parseInline( $folded, array $regions, $sourceRef ) {
		return S46_C15005_Parser_OrgInline::parse( $folded, $regions, $sourceRef );
	}
}
