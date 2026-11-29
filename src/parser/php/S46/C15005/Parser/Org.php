<?php

/**
 * Simplified org-mode parser stage: consumes {sourceLocation, text} line
 * tokens (as produced by S46_C15005_Common_LineSplitter) and emits
 * S46_C15005_Doc_Events building a Document tree.
 *
 * Instance usage (push-sink): nest it between splitter and sink —
 *
 *   $sink = new S46_C15005_Doc_TreeSink();
 *   $org = new S46_C15005_Parser_Org($sink);
 *   $splitter = new S46_C15005_Common_LineSplitter($sourceRef, $org);
 *   $source->writeTo($splitter); $splitter(null);
 *
 * or use the static parseBlob() convenience.
 *
 * v1 grammar (deliberately simplified; see README status):
 *  - "*..****** Title" at column zero opens a Section (nesting by level);
 *    the title becomes a Headline node's inline text.
 *  - "- x", "+ x", indented "* x" are Items, nested by indentation; the
 *    marker character is preserved for re-emission.
 *  - Non-blank lines that are neither fold into the innermost open Item, or
 *    into a Paragraph. Soft line breaks become single spaces (canonical:
 *    guarantees parse(emit(...)) fixpoint).
 *  - Blank lines close paragraphs and items.
 *  - Everything else (TODO keywords, #+ settings, tables, src blocks) is
 *    carried as plain text for now; each will get its own node type when
 *    handled.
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

	/** @var array tokens of the open paragraph, [] if none */
	private $paraLines = [];

	/** @var array stack of open items: {indent, marker, parts, partsLoc, startLoc, endLoc} */
	private $items = [];

	public function __construct( callable $sink ) {
		$this->sink = $sink;
	}

	/**
	 * Parse a whole source document; returns the root Document node array.
	 * $source plays the role of the source itself (bytes); $sourceRef is
	 * merely its name/URI, stamped into every produced sourceLocation.
	 */
	public static function parseBlob( Nife_Blob $source, $sourceRef ) {
		$sink = new S46_C15005_Doc_TreeSink();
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
		if( preg_match( self::HEADLINE_RE, $text, $m ) ) {
			$this->finishLineContent();
			$this->closeItems();
			$this->openSection( strlen( $m[1] ), trim( $m[2] ), $loc );
		} else if( preg_match( self::BLANK_RE, $text ) ) {
			$this->finishLineContent();
			$this->closeItems();
		} else if( preg_match( self::ITEM_RE, $text, $m ) ) {
			$this->finishParagraph();
			$this->openItem( strlen( $m[1] ), $m[2], trim( $m[3] ), $loc );
		} else {
			$this->contentLine( trim( $text ), $loc );
		}
		$this->touchSections( $loc );
	}

	// --- structure ---

	private function startDocumentIfNeeded() {
		if( $this->docStarted ) return;
		$this->docStarted = true;
		$this->emitNode( S46_C15005_Doc_Events::OPEN, [ 'classRef' => S46_C15005_Doc_Nodetypes::DOCUMENT ] );
	}

	private function endDocument() {
		if( !$this->docStarted ) $this->startDocumentIfNeeded(); // empty input still yields a Document
		$this->emitClose( null );
	}

	private function openSection( $level, $title, array $loc ) {
		while( $this->sections !== [] && $this->sections[count( $this->sections ) - 1]['level'] >= $level ) {
			$this->closeSection();
		}
		$this->sections[] = [ 'level' => $level, 'startLoc' => $loc, 'endLoc' => $loc ];
		$this->emitNode( S46_C15005_Doc_Events::OPEN, [ 'classRef' => S46_C15005_Doc_Nodetypes::SECTION ] );
		$this->emitNode( S46_C15005_Doc_Events::OPEN_CLOSE, [
			'classRef' => S46_C15005_Doc_Nodetypes::HEADLINE,
			'level' => $level,
			'children' => [ $this->makeText( [ $title ], $loc, $loc ) ],
			'sourceLocation' => $loc,
		] );
	}

	private function closeSection() {
		$frame = array_pop( $this->sections );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	private function openItem( $indent, $marker, $content, array $loc ) {
		while( $this->items !== [] && $indent <= $this->items[count( $this->items ) - 1]['indent'] ) {
			$this->closeItem();
		}
		if( $this->items !== [] ) $this->finishItemText(); // parent's text ends where a child begins
		$this->items[] = [
			'indent' => $indent, 'marker' => $marker,
			'parts' => $content === '' ? [] : [ $content ],
			'partsLoc' => $content === '' ? null : $loc, 'partsEndLoc' => $content === '' ? null : $loc,
			'startLoc' => $loc, 'endLoc' => $loc,
		];
		$this->emitNode( S46_C15005_Doc_Events::OPEN, [
			'classRef' => S46_C15005_Doc_Nodetypes::ITEM,
			'marker' => $marker,
			'sourceLocation' => $loc,
		] );
	}

	private function closeItem() {
		$frame = array_pop( $this->items );
		$this->flushItemText( $frame );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	private function flushItemText( array $frame ) {
		if( $frame['parts'] === [] || $frame['partsLoc'] === null ) return;
		$this->emitNode( S46_C15005_Doc_Events::OPEN_CLOSE, $this->makeText(
			$frame['parts'], $frame['partsLoc'], $frame['partsEndLoc'] ) );
	}

	private function closeItems() {
		while( $this->items !== [] ) $this->closeItem();
	}

	private function contentLine( $text, array $loc ) {
		if( $text === '' ) return;
		if( $this->items !== [] ) {
			$top = count( $this->items ) - 1;
			if( $this->items[$top]['parts'] === [] ) $this->items[$top]['partsLoc'] = $loc;
			$this->items[$top]['parts'][] = $text;
			$this->items[$top]['partsEndLoc'] = $loc;
			$this->items[$top]['endLoc'] = $loc;
		} else {
			$this->paraLines[] = [ 'text' => $text, 'loc' => $loc ];
		}
	}

	private function finishLineContent() {
		$this->finishParagraph();
		$this->finishItemText();
	}

	private function finishItemText() {
		if( $this->items === [] ) return;
		$top = count( $this->items ) - 1;
		$frame = $this->items[$top];
		$this->flushItemText( $frame );
		$this->items[$top]['parts'] = [];
		$this->items[$top]['partsLoc'] = null;
	}

	private function finishParagraph() {
		if( $this->paraLines === [] ) return;
		$first = $this->paraLines[0];
		$last = $this->paraLines[count( $this->paraLines ) - 1];
		$this->emitNode( S46_C15005_Doc_Events::OPEN_CLOSE, [
			'classRef' => S46_C15005_Doc_Nodetypes::PARAGRAPH,
			'children' => [ $this->makeText(
				array_column( $this->paraLines, 'text' ), $first['loc'], $last['loc'] ) ],
			'sourceLocation' => $this->mergeLoc( $first['loc'], $last['loc'] ),
		] );
		$this->paraLines = [];
	}

	private function closeAll() {
		$this->finishLineContent();
		$this->closeItems();
		while( $this->sections !== [] ) $this->closeSection();
	}

	private function touchSections( array $loc ) {
		foreach( $this->sections as $i => $frame ) {
			$this->sections[$i]['endLoc'] = $loc;
		}
	}

	// --- nodes ---

	private function makeText( array $parts, array $startLoc, array $endLoc ) {
		return [
			'classRef' => S46_C15005_Doc_Nodetypes::TEXT,
			'text' => implode( ' ', $parts ),
			'sourceLocation' => $this->mergeLoc( $startLoc, $endLoc ),
		];
	}

	private function mergeLoc( array $start, array $end ) {
		return S46_C15005_Common_SourceLocation::create(
			$start['source'], $start['startByte'], $start['startLine'], $start['startCol'],
			$end['endByte'], $end['endLine'], $end['endCol'] );
	}

	private function emitNode( $kind, array $node ) {
		($this->sink)( [ 'event' => $kind, 'node' => $node ] );
	}

	private function emitClose( $sourceLocation ) {
		($this->sink)( [ 'event' => S46_C15005_Doc_Events::CLOSE, 'sourceLocation' => $sourceLocation ] );
	}
}
