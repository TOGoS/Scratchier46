<?php

/**
 * Generic utilities for TOGoS_TS1009 model trees (plain arrays tagged by
 * classRef, children under 'children', URLs under 'url'). Deliberately
 * format-agnostic and callback-driven: this project does many one-off tree
 * edits (sanitize schemes, drop or restyle warning nodes, rewrite links to a
 * proxy, ...) and each should be a closure here, not a bespoke recursive
 * function per use case.
 *
 * @see S46_C15004_DescriptionFormatter for the first consumer.
 */
class S46_C15004_TreeUtil
{
	/**
	 * Bottom-up map: $fn receives every node after its children have been
	 * mapped, and returns the replacement node ($fn must not drop nodes;
	 * rewriteUrls() covers the splice case). Structure untouched otherwise.
	 */
	public static function mapNodes( array $node, callable $fn ) {
		if( isset($node['children']) && is_array($node['children']) ) {
			$kids = [];
			foreach( $node['children'] as $child ) $kids[] = self::mapNodes($child, $fn);
			$node['children'] = $kids;
		}
		return $fn($node);
	}

	/**
	 * Visit every node that carries a 'url' (Link, Image, and anything future
	 * formats add). $fn receives ($url, $node) and returns either a replacement
	 * URL string, or null to strip the node entirely, splicing its children
	 * (label/alt text) into the parent in its place.
	 */
	public static function rewriteUrls( array $node, callable $fn ) {
		if( !isset($node['children']) || !is_array($node['children']) ) return $node;
		$kids = [];
		foreach( $node['children'] as $child ) {
			$child = self::rewriteUrls($child, $fn);
			if( isset($child['url']) ) {
				$newUrl = $fn($child['url'], $child);
				if( $newUrl === null ) {	// strip: unwrap to children inline
					foreach( $child['children'] ?? [] as $grand ) $kids[] = $grand;
					continue;
				}
				$child['url'] = $newUrl;
			}
			$kids[] = $child;
		}
		$node['children'] = $kids;
		return $node;
	}
}
