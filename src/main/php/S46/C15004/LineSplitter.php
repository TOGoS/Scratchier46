<?php

/**
 * Streaming stage: turns byte chunks into whole lines for a downstream line
 * consumer. Buffers a partial tail so chunk boundaries never matter.
 *
 * Only LF ends a line; a single CR immediately before an LF is dropped, any
 * other CR is ordinary text. Invoke with null to flush a final unterminated
 * line and signal end-of-input.
 *
 * @see S46_C15004_TOGETLTSVParser for the line consumer this typically feeds.
 */
class S46_C15004_LineSplitter
{
	/** @var callable(string|null $line):void downstream line sink */
	private $downstream;

	/** @var string text after the last LF, not yet emitted */
	private $pending = '';

	public function __construct( callable $downstream ) {
		$this->downstream = $downstream;
	}

	/** Feed one chunk, or null to flush the tail and signal end-of-input. */
	public function __invoke( $chunk ) {
		if( $chunk === null ) {
			if( $this->pending !== '' ) ($this->downstream)($this->pending);
			($this->downstream)(null);
			return;
		}
		// Prepend the carried tail so a CR/LF pair split across chunks rejoins.
		$parts = explode("\n", $this->pending.$chunk);
		$this->pending = array_pop($parts);
		foreach( $parts as $line ) {
			$length = strlen($line);
			if( $length > 0 && $line[$length - 1] === "\r" ) $line = substr($line, 0, $length - 1);
			($this->downstream)($line);
		}
	}
}
