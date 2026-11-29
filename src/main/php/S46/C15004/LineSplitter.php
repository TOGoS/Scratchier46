<?php

/**
 * Streaming stage: turns byte chunks into whole lines for a downstream line
 * consumer. Buffers a partial tail so chunk boundaries never matter and no full
 * text is materialized.
 *
 * Only LF ends a line. A single CR immediately before an LF is dropped; any
 * other CR is ordinary text. Invoke with null to flush a final unterminated
 * line and signal end-of-input downstream.
 */
class S46_C15004_LineSplitter
{
	/** @var callable(?string):void downstream line sink */
	private $downstream;

	/** @var string text accumulated since the last LF */
	private $pending = '';

	public function __construct( callable $downstream ) {
		$this->downstream = $downstream;
	}

	/** Feed one chunk, or null to flush the tail and signal end-of-input. */
	public function __invoke( $chunk ) {
		if( $chunk === null ) {
			if( $this->pending !== '' ) $this->emit(false);
			call_user_func($this->downstream, null);
			return;
		}
		$len = strlen($chunk);
		for( $i = 0; $i < $len; ++$i ) {
			$c = $chunk[$i];
			if( $c === "\n" ) $this->emit(true);
			else $this->pending .= $c;
		}
	}

	private function emit( $terminated ) {
		$length = strlen($this->pending);
		if( $terminated && $length > 0 && $this->pending[$length - 1] === "\r" ) {
			$this->pending = substr($this->pending, 0, $length - 1);
		}
		$line = $this->pending;
		$this->pending = '';
		call_user_func($this->downstream, $line);
	}
}
