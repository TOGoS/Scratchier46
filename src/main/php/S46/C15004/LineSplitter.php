<?php

/**
 * Streaming line-splitting stage: turns byte chunks into whole lines.
 *
 * Modeled on the Java OrgLineSplitter's `Consumer<Optional<String>>` contract,
 * expressed with PHP's `?string`: feed it chunks, then null to signal
 * end-of-input. It is invokable (so usable directly as a writeTo callback), and
 * calling it with null flushes any partial final line before signaling EOF.
 *
 * It forwards each complete line to a downstream line sink (a callable taking
 * ?string), buffering any partial tail until the next chunk, so chunk
 * boundaries never matter and no full text is ever materialized.
 *
 * Only LF ends a line. A single CR immediately before an LF is dropped; any
 * other CR is ordinary text. A trailing LF terminates the current line; it does
 * not invent an extra empty line (use "\n\n" for that).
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

	/**
	 * Consume one chunk, or null to flush the tail and signal end-of-input.
	 * Being invokable, an instance is directly usable as a Nife_Blob::writeTo
	 * callback; signal EOF by calling it with null.
	 */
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
