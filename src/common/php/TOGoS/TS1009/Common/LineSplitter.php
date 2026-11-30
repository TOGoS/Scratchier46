<?php

/**
 * Streaming stage (push-sink): turns byte chunks into line tokens for a
 * downstream consumer, buffering a partial tail so chunk boundaries never
 * matter. Generalization of Scratchier46-C15004's splitter: tokens carry
 * {sourceLocation, text} instead of bare strings, so downstream stages can
 * attach provenance without re-counting anything.
 *
 * Termination: only LF ends a line; a single CR immediately before an LF is
 * dropped as terminator, any other CR is ordinary content. Invoke with null
 * to flush a final unterminated line and forward end-of-input exactly once.
 *
 * Multi-byte safety: all tracking is byte-based, and UTF-8 sync is preserved
 * by construction — splits happen only at LF and spans only at UTF-8
 * boundaries (LF is never a continuation byte), so no emitted text can cut a
 * codepoint in half. Byte offsets are columns' little siblings; convert to
 * character columns in whatever stage actually needs them.
 */
class TOGoS_TS1009_Common_LineSplitter
{
	/** @var string label for the source (URI, filename, ...), stamped into locations */
	private $sourceRef;

	/** @var callable(array|null $token):void downstream line sink */
	private $downstream;

	/** @var string text after the last LF, not yet emitted */
	private $pending = '';

	/** @var int absolute byte offset where $pending starts */
	private $lineStartByte = 0;

	/** @var int zero-based index of the line currently being accumulated */
	private $lineIndex = 0;

	public function __construct( $sourceRef, callable $downstream ) {
		$this->sourceRef = $sourceRef;
		$this->downstream = $downstream;
	}

	/** Feed one chunk, or null to flush the tail and signal end-of-input. */
	public function __invoke( $chunk ) {
		if( $chunk === null ) {
			if( $this->pending !== '' ) $this->emit($this->pending);
			($this->downstream)(null);
			return;
		}
		// Prepend the carried tail so a CR/LF pair split across chunks rejoins.
		$parts = explode("\n", $this->pending.$chunk);
		$this->pending = array_pop($parts);
		foreach( $parts as $part ) {
			$consumed = strlen($part) + 1; // through the LF
			$text = $part;
			if( $text !== '' && $text[strlen($text) - 1] === "\r" ) $text = substr($text, 0, -1);
			$this->emit($text);
			$this->lineStartByte += $consumed;
		}
	}

	/** Emit one complete line token; its span excludes the terminator. */
	private function emit( $text ) {
		$len = strlen($text);
		($this->downstream)([
			'sourceLocation' => TOGoS_TS1009_Common_SourceLocation::create(
				$this->sourceRef, $this->lineStartByte, $this->lineIndex, 0,
				$this->lineStartByte + $len, $this->lineIndex, $len),
			'text' => $text,
		]);
		$this->lineIndex++;
	}
}
