<?php

/**
 * Canonical classRef URIs for v1 node types (vocab/c15005.tef documents
 * their meanings; type strings are the "class" in this classless data
 * model — arrays for data, per project convention).
 */
class S46_C15005_Doc_Nodetypes
{
	public const SPACE = 'tag:nuke24.net,2026-11:s46c15005:';

	public const DOCUMENT = self::SPACE.'nodetype:Document';
	public const SECTION = self::SPACE.'nodetype:Section';
	public const HEADLINE = self::SPACE.'nodetype:Headline';
	public const PARAGRAPH = self::SPACE.'nodetype:Paragraph';
	public const ITEM = self::SPACE.'nodetype:Item';
	public const TEXT = self::SPACE.'nodetype:Text';

	private function __construct() {} // constants container
}
