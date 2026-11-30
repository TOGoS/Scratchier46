<?php

/**
 * Push-sink assembling the Open/Open+Close/Close event stream into a nested
 * node tree (the "mountain top"). Format-agnostic: parsers emit events, this
 * is the default terminal consumer, and streaming-only sinks can instead
 * subscribe to the event stream directly.
 *
 * Consume via __invoke($event), terminated by null exactly once; getRoot()
 * then returns the single root node array.
 */
class TOGoS_TS1009_Common_TreeSink
{
	/** @var array stack of nodes currently open (innermost last) */
	private $stack = [];

	/** @var array|null the completed root */
	private $root = null;

	/** @var bool whether end-of-input was handled */
	private $done = false;

	public function __invoke( $event ) {
		if( $this->done ) {
			throw new RuntimeException( $event === null
				? 'TreeSink: duplicate end-of-input marker'
				: 'TreeSink: event after end of input' );
		}
		if( $event === null ) {
			if( $this->stack !== [] ) {
				throw new RuntimeException( 'TreeSink: end of input with '.count( $this->stack ).' node(s) still open' );
			}
			$this->done = true;
			return;
		}
		switch( $event['event'] ) {
			case TOGoS_TS1009_Common_Events::OPEN:
				$node = $event['node'];
				$node['children'] = [];
				$this->stack[] = $node;
				break;
			case TOGoS_TS1009_Common_Events::OPEN_CLOSE:
				$this->append( $event['node'] );
				break;
			case TOGoS_TS1009_Common_Events::CLOSE:
				if( $this->stack === [] ) throw new RuntimeException( 'TreeSink: close with nothing open' );
				$node = array_pop( $this->stack );
				if( isset( $event['sourceLocation'] ) ) $node['sourceLocation'] = $event['sourceLocation'];
				$this->append( $node );
				break;
			default:
				throw new RuntimeException( 'TreeSink: unknown event kind '.var_export( $event['event'], true ) );
		}
	}

	/** @return array the root node; only valid after end-of-input. */
	public function getRoot() {
		if( !$this->done ) throw new RuntimeException( 'TreeSink: getRoot before end of input' );
		if( $this->root === null ) throw new RuntimeException( 'TreeSink: no root was produced' );
		return $this->root;
	}

	private function append( array $node ) {
		if( $this->stack === [] ) {
			if( $this->root !== null ) throw new RuntimeException( 'TreeSink: more than one root node' );
			$this->root = $node;
		} else {
			$index = count( $this->stack ) - 1;
			$this->stack[$index]['children'][] = $node;
		}
	}
}
