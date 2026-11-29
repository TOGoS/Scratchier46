<?php

/**
 * Shared block-assembly machinery for line-token parsers (org, markdown):
 * the Section stack, Item stack, Paragraph accumulation, Document lifecycle,
 * and byte-span bookkeeping are format-agnostic. Subclasses supply
 * dispatchLine() -- the per-line classification that decides which primitive
 * to call (and may emit their own node types directly, e.g. fenced code) --
 * plus parseInline() for the format's inline layer.
 *
 * Push-sink discipline per push-sinks.md: invokable stages, downstream
 * stored at construction, null end-of-input forwarded exactly once after
 * flushing all buffers.
 */
abstract class S46_C15005_Parser_BlockBuilder
{
	protected const BLANK_RE = '/^[ \t]*$/';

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
		$parser = new static( $sink );
		$splitter = new S46_C15005_Common_LineSplitter( $sourceRef, $parser );
		$source->writeTo( $splitter );
		$splitter( null );
		return $sink->getRoot();
	}

	/** Feed one line token, or null for end-of-input. */
	public function __invoke( $lineToken ) {
		if( $lineToken === null ) {
			$this->finalizeOpenBlocks();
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
		$blank = $this->dispatchLine( $text, $loc );
		if( !$blank ) {
			if( $this->firstContentLoc === null ) $this->firstContentLoc = $loc;
			$this->lastContentLoc = $loc;
			$this->touchOpenStructures( $loc );
		}
	}

	/**
	 * Classify and apply one line; returns true if it was a blank line.
	 * Implementations may call the protected primitives below in any
	 * combination, and may emit nodes directly for constructs the shared
	 * primitives don't cover (fenced code, tables, ...).
	 */
	abstract protected function dispatchLine( $text, array $loc );

	/** EOF hook for subclasses with open constructs to flush (e.g. fences). */
	protected function finalizeOpenBlocks() {}

	/** Inline tokenizer for this format (e.g. OrgInline::parse). */
	abstract protected function parseInline( $folded, array $regions, $sourceRef );

	// --- primitives ---

	protected function startDocumentIfNeeded() {
		if( $this->docStarted ) return;
		$this->docStarted = true;
		$this->emitNode( S46_C15005_Common_Events::OPEN, [ 'classRef' => S46_C15005_Common_Nodetypes::DOCUMENT ] );
	}

	protected function endDocument() {
		if( !$this->docStarted ) $this->startDocumentIfNeeded(); // empty input still yields a Document
		// Blank-only documents still span their lines; truly empty input (no
		// lines at all) is the sole documented sourceLocation exception.
		$start = $this->firstContentLoc ?? $this->firstLineLoc;
		$end = $this->lastContentLoc ?? $this->lastLineLoc;
		$this->emitClose( $start === null ? null : $this->mergeLoc( $start, $end ) );
	}

	protected function openSection( $level, array $titlePart, array $loc ) {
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

	protected function closeSection() {
		$frame = array_pop( $this->sections );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	protected function openItem( $indent, $marker, array $contentPart, array $loc ) {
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

	protected function closeItem() {
		$frame = array_pop( $this->items );
		$this->emitPendingText( $frame );
		$this->emitClose( $this->mergeLoc( $frame['startLoc'], $frame['endLoc'] ) );
	}

	protected function closeItems() {
		while( $this->items !== [] ) $this->closeItem();
	}

	protected function contentLine( $raw, array $loc ) {
		$part = $this->part( $raw, $loc, 0 );
		if( $part['text'] === '' ) return;
		if( $this->items !== [] ) {
			$top = count( $this->items ) - 1;
			$this->items[$top]['parts'][] = $part;
		} else {
			$this->paraParts[] = $part;
		}
	}

	protected function finishLineContent() {
		$this->finishParagraph();
		$this->finishItemText();
	}

	protected function finishItemText() {
		if( $this->items === [] ) return;
		$top = count( $this->items ) - 1;
		$this->emitPendingText( $this->items[$top] );
		$this->items[$top]['parts'] = [];
	}

	protected function emitPendingText( array $frame ) {
		if( $frame['parts'] === [] ) return;
		foreach( $this->inlineNodes( $frame['parts'] ) as $node ) {
			$this->emitNode( S46_C15005_Common_Events::OPEN_CLOSE, $node );
		}
	}

	protected function finishParagraph() {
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

	protected function closeAll() {
		$this->finishLineContent();
		$this->closeItems();
		while( $this->sections !== [] ) $this->closeSection();
	}

	protected function isBlank( $text ) {
		return (bool) preg_match( self::BLANK_RE, $text );
	}

	/**
	 * One pending inline source segment: trimmed text plus the absolute byte
	 * where that text begins. $lineOffset locates $raw within its line
	 * (regex capture offset, or 0 to start at the line beginning).
	 */
	protected function part( $raw, array $loc, $lineOffset ) {
		// ltrim()'s default class matches trim()'s, so absStart skips exactly
		// what `text` lost to trimming (strspn of " \t" would undercount
		// exotic-but-legal trimmables like a lone leading CR).
		return [
			'text' => trim( $raw ),
			'absStart' => $loc['startByte'] + $lineOffset + ( strlen( $raw ) - strlen( ltrim( $raw ) ) ),
			'loc' => $loc,
		];
	}

	protected function partLoc( array $part ) {
		$loc = $part['loc'];
		$len = strlen( $part['text'] );
		// Span just the trimmed text, not the full line's whitespace.
		return S46_C15005_Common_SourceLocation::create(
			$loc['source'], $part['absStart'], $loc['startLine'], $part['absStart'] - $loc['startByte'],
			$part['absStart'] + $len, $loc['startLine'], $part['absStart'] + $len - $loc['startByte'] );
	}

	/** Fold parts with single spaces and run the format's inline parser. */
	protected function inlineNodes( array $parts ) {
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
		return $this->parseInline( $folded, $regions, $parts[0]['loc']['source'] );
	}

	protected function emitNode( $kind, array $node ) {
		($this->sink)( [ 'event' => $kind, 'node' => $node ] );
	}

	protected function emitClose( $sourceLocation ) {
		($this->sink)( [ 'event' => S46_C15005_Common_Events::CLOSE, 'sourceLocation' => $sourceLocation ] );
	}

	private function touchOpenStructures( array $loc ) {
		foreach( $this->sections as $i => $frame ) {
			$this->sections[$i]['endLoc'] = $loc;
		}
		foreach( $this->items as $i => $frame ) {
			$this->items[$i]['endLoc'] = $loc;
		}
	}

	private function mergeLoc( array $start, array $end ) {
		return S46_C15005_Common_SourceLocation::create(
			$start['source'], $start['startByte'], $start['startLine'], $start['startCol'],
			$end['endByte'], $end['endLine'], $end['endCol'] );
	}
}
