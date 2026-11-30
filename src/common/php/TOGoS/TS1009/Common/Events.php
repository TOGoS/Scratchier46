<?php

/**
 * Event kinds for the "almost-nested" stream: the isomorphic encoding of a
 * node tree as Open(nodeStub) / Open+Close(completeLeafOrInline) /
 * Close([finalSourceLocation]) sequences. Sinks (e.g. Common_TreeSink)
 * reconstruct the tree; emitters for formats that tolerate it can consume
 * the stream directly.
 *
 * Event payloads (plain arrays):
 *  - ['event' => OPEN,       'node' => stub-without-children]
 *  - ['event' => OPEN_CLOSE, 'node' => complete-node]
 *  - ['event' => CLOSE,      'sourceLocation' => final|null]
 *
 * @see TOGoS_TS1009_Common_TreeSink
 */
class TOGoS_TS1009_Common_Events
{
	public const OPEN = 'open';
	public const OPEN_CLOSE = 'openClose';
	public const CLOSE = 'close';

	private function __construct() {} // constants container
}
