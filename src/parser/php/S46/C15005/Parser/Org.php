<?php

/**
 * Simplified org-mode parser stage: consumes {sourceLocation, text} line
 * tokens (as produced by S46_C15005_Common_LineSplitter) and emits
 * S46_C15005_Common_Events building a Document tree.
 *
 * Instance usage (push-sink): nest it between splitter and sink —
 *
 *   $sink = new S46_C15005_Common_TreeSink();
 *   $org = new S46_C15005_Parser_Org($sink);
 *   $splitter = new S46_C15005_Common_LineSplitter($sourceRef, $org);
 *   $source->writeTo($splitter); $splitter(null);
 *
 * or use the static parseBlob() convenience.
 *
 * v1 grammar (deliberately simplified; see README status):
 *  - "*..****** Title" at column zero opens a Section (nesting by level);
 *    the title is inline-parsed (OrgInline) into a Headline node.
 *  - "- x", "+ x", indented "* x" are Items, nested by indentation; the
 *    marker character is preserved for re-emission.
 *  - Other non-blank lines fold into the innermost open Item, or into a
 *    Paragraph. Soft line breaks become single spaces (canonical:
 *    guarantees the parse(emit(...)) fixpoint); inline markup is tokenized
 *    across the folded text with byte-accurate spans.
 *  - Blank lines close paragraphs and items.
 *  - TODO keywords, #+ settings, tables and src blocks are carried as
 *    plain text for now; each will get its own node type when handled.
 */
class S46_C15005_Parser_Org
{
	private const HEADLINE_RE = '/^(\*{1,6})[ \t]+(.*)$/';
	private const ITEM_RE = '/^([ \t]*)([-+*])[ \t]+(.*)$/';
	private const BLANK_RE = '/^[ \t]*$/';

	/** @var callable(array|null $event):void */
	private $sink;

	/** @var bool whether the Document node has been opened */
	private $docStarted = false;

	/** @var array stack of open sections: {level, startLoc, endLoc} */
	private $sections = [];

	/** @var array pending paragraph lines as inline parts, [] if none */
	private $paraParts = [];

	/** @var array stack of open items: {indent, marker, parts, startLoc, endLoc} */
	private $items = [];

	/** @var array|null first and last non-blank line locations, for the Document span */
	private $firstContentLoc = null;
	private $lastContentLoc = null;

	/** @var array|null first and last line locations of any kind (blank-only docs) */
	private $firstLineLoc = null;
	private $lastLineLoc = null;

	public function __construct( callable $sink ) {
		$this->sink = $sink;
	}

	/**
	 * Parse a whole source document; returns the root Document node array.
	 * $source plays the role of the source itself (bytes); $sourceRef is
	 * merely its name/URI, stamped into every produced sourceLocation.
	 */
	public static function parseBlob( Nife_Blob $source, $sourceRef ) {
		$sink = new S46_C15005_Common_TreeSink();
		$parser = new self( $sink );
		$splitter = new S46_C15005_Common_LineSplitter( $sourceRef, $parser );
		$source->writeTo( $splitter );
		$splitter( null );
		return $sink->getRoot();
	}

	/** Feed one line token, or null for end-of-input. */
	public function __invoke( $lineToken ) {
		if( $lineToken === null ) {
			$this->finishLineContent();
			$this->closeAll();
			$this->endDocument();
			($this->sink)( null );
			return;
		}
		$this->startDocumentIfNeeded();
		$text = $lineToken['text'];
		$loc = $lineToken['sourceLocation'];
		if( $this->firstLineLoc === null ) $this->firstLineLoc = $loc;
		$this->lastLineLoc = $loc;
		$blank = (bool) preg_match( self::BLANK_RE, $text );
		if( !$blank ) {
			if( $this->firstContentLoc === null ) $this->firstContentLoc = $loc;
			$this->lastContentLoc = $loc;
		}
		if( preg_match( self::HEADLINE_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishLineContent();
			$this->closeItems();
			$this->openSection( strlen( $m[1][0] ),
				$this->part( $m[2][0], $loc, $m[2][1] ), $loc );
		} else if( $blank ) {
			$this->finishLineContent();
			$this->closeItems();
		} else if( preg_match( self::ITEM_RE, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$this->finishParagraph();
			$this->openItem( strlen( $m[1][0] ), $m[2][0],
				$this->part( $m[3][0], $loc, $m[3][1] ), $loc );
		} else {
			$this->contentLine( $text, $loc );
		}
		if( !$blank ) $this->touchOpenStructures( $loc );
	}

	// --- structure ---

	private function startDocumentIfNeeded() {
		if( $this->docStarted ) return;
		$this->docStarted = true;
		$this->emitNode( S46_C15005_Common_Events::OPEN, [ 'classRef' => S46_C15005_Common_Nodetypes::DOCUMENT ] );
	}

	private function endDocument() {
		if( !$this->docStarted ) $this->startDocumentIfNeeded(); // empty input still yields a Document
		// Blank-only documents still span their lines; truly empty input (no
		// lines at all) is the sole documented sourceLocation exception.
		$start = $this->firstContentLoc ?? $this->firstLineLoc;
		$end = $this->lastContentLoc ?? $this->lastLineLoc;
		$this->emitClose( $start === null ? null : $this->mergeLoc( $start, $end ) );
	}

	private function openSection( $level, array $titlePart, array $loc ) {
		while( $this->sections !== [] && $this->sections[count( $this->sections ) - 1]['level'] >= $level ) {
			$this->closeSection();
		}
		$this->sections[] = [ 'level' => $level, 'startLoc' => $loc, 'endLoc' => $loc ];
		$this->emitNode( S46_C15005_Common_Events::OPEN, [ 'classRef' => S46_C15005_Common_Nodetypes::SECTION ] );
		$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, [
			'classRef' => S46_C15005_Common_Nodetypes::HEADLINE,
			'level' => $level,
			'children' => $titlePart['text'] === '' ? [] : $this->inlineNodes( [ $titlePart ] ),
			'sourceLocation' => $loc,
		] );
	}

	private function closeSection() {
		$frame = array_pop( $this->sections );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	private function openItem( $indent, $marker, array $contentPart, array $loc ) {
		while( $this->items !== [] && $indent <= $this->items[count( $this->items ) - 1]['indent'] ) {
			$this->closeItem();
		}
		if( $this->items !== [] ) $this->finishItemText(); // parent's text ends where a child begins
		$this->items[] = [
			'indent' => $indent, 'marker' => $marker,
			'parts' => $contentPart['text'] === '' ? [] : [ $contentPart ],
			'startLoc' => $loc, 'endLoc' => $loc,
		];
		$this->emitNode( S46_C15005_Common_Events::OPEN, [
			'classRef' => S46_C15005_Common_Nodetypes::ITEM,
			'marker' => $marker,
			'sourceLocation' => $loc,
		] );
	}

	private function closeItem() {
		$frame = array_pop( $this->items );
		$this->emitPendingText( $frame );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	private function closeItems() {
		while( $this->items !== [] ) $this->closeItem();
	}

	private function contentLine( $raw, array $loc ) {
		$part = $this->part( $raw, $loc, 0 );
		if( $part['text'] === '' ) return;
		if( $this->items !== [] ) {
			$top = count( $this->items ) - 1;
			$this->items[$top]['parts'][] = $part;
		} else {
			$this->paraParts[] = $part;
		}
	}

	private function finishLineContent() {
		$this->finishParagraph();
		$this->finishItemText();
	}

	private function finishItemText() {
		if( $this->items === [] ) return;
		$top = count( $this->items ) - 1;
		$this->emitPendingText( $this->items[$top] );
		$this->items[$top]['parts'] = [];
	}

	/** Flush an item frame's pending continuation lines as inline nodes. */
	private function emitPendingText( array $frame ) {
		if( $frame['parts'] === [] ) return;
		foreach( $this->inlineNodes( $frame['parts'] ) as $node ) {
			$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, $node );
		}
	}

	private function finishParagraph() {
		if( $this->paraParts === [] ) return;
		$first = $this->paraParts[0];
		$last = $this->paraParts[count( $this->paraParts ) - 1];
		$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, [
			'classRef' => S46_C15005_Common_Nodetypes::PARAGRAPH,
			'children' => $this->inlineNodes( $this->paraParts ),
			'sourceLocation' => $this->mergeLoc( $this->partLoc( $first ), $this->partLoc( $last ) ),
		] );
		$this->paraParts = [];
	}

	private function closeAll() {
		$this->finishLineContent();
		$this->closeItems();
		while( $this->sections !== [] ) $this->closeSection();
	}

	/** Extend every open section AND item frame to this line (ancestor spans
	 *  cover their descendants' content; blank lines are never stamped). */
	private function touchOpenStructures( array $loc ) {
		foreach( $this->sections as $i => $frame ) {
			$this->sections[$i]['endLoc'] = $loc;
		}
		foreach( $this->items as $i => $frame ) {
			$this->items[$i]['endLoc'] = $loc;
		}
	}

	// --- inline ---

	/**
	 * One pending inline source segment: trimmed text plus the absolute byte
	 * where that text begins. $lineOffset locates $raw within its line
	 * (regex capture offset, or 0 to let the leading-whitespace skip apply).
	 */
	private function part( $raw, array $loc, $lineOffset ) {
		// ltrim()'s default class matches trim()'s, so absStart skips exactly
		// what `text` lost to trimming (strspn of " \t" would undercount
		// exotic-but-legal trimmables like a lone leading CR).
		return [
			'text' => trim( $raw ),
			'absStart' => $loc['startByte'] + $lineOffset + ( strlen( $raw ) - strlen( ltrim( $raw ) ) ),
			'loc' => $loc,
		];
	}

	private function partLoc( array $part ) {
		$loc = $part['loc'];
		$len = strlen( $part['text'] );
		// Span just the trimmed text, not the full line's whitespace.
		return S46_C15005_Common_SourceLocation::create(
			$loc['source'], $part['absStart'], $loc['startLine'], $part['absStart'] - $loc['startByte'],
			$part['absStart'] + $len, $loc['startLine'], $part['absStart'] + $len - $loc['startByte'] );
	}

	/** Fold parts with single spaces and tokenize the result as org inline. */
	private function inlineNodes( array $parts ) {
		$folded = '';
		$regions = [];
		foreach( $parts as $p ) {
			if( $regions !== [] ) $folded .= ' '; // the fold space, in no region
			$regions[] = [
				'foldStart' => strlen( $folded ),
				'foldLen' => strlen( $p['text'] ),
				'absStart' => $p['absStart'],
				'line' => $p['loc']['startLine'],
				'lineStartByte' => $p['loc']['startByte'],
			];
			$folded .= $p['text'];
		}
		return S46_C15005_Parser_OrgInline::parse( $folded, $regions, $parts[0]['loc']['source'] );
	}

	// --- nodes ---

	private function mergeLoc( array $start, array $end ) {
		return S46_C15005_Common_SourceLocation::create(
			$start['source'], $start['startByte'], $start['startLine'], $start['startCol'],
			$end['endByte'], $end['endLine'], $end['endCol'] );
	}

	private function emitNode( $kind, array $node ) {
		($this->sink)( [ 'event' => $kind, 'node' => $node ] );
	}

	private function emitClose( $sourceLocation ) {
		($this->sink)( [ 'event' => S46_C15005_Common_Events::CLOSE, 'sourceLocation' => $sourceLocation ] );
	}
}
