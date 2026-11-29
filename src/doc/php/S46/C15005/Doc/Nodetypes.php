<?php

/**
 * Canonical classRef URIs for v1 node types (vocab/c15005.tef documents
 * their meanings; type strings are the "class" in this classless data
 * model — arrays for data, per project convention).
 */
class S46_C15005_Doc_Nodetypes
{
	public const SPACE = 'tag:nuke24.net,2026-11:s46c15005:';

	public const DOCUMENT = self::SPACE.'NodeType:Document';
	public const FRAGMENT = self::SPACE.'NodeType:Fragment';
	public const SECTION = self::SPACE.'NodeType:Section';
	public const HEADLINE = self::SPACE.'NodeType:Headline';
	public const PARAGRAPH = self::SPACE.'NodeType:Paragraph';
	public const ITEM = self::SPACE.'NodeType:Item';
	public const TEXT = self::SPACE.'NodeType:Text';

	private function __construct() {} // constants container
}
