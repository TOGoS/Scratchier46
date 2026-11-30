<?php

/**
 * Tests for the generic TS1009-tree utilities: node mapping and URL
 * rewrite/strip with child splicing. Operates on hand-built trees to keep
 * behavior independent of any particular parser's output.
 *
 * @see S46_C15004_TreeUtil
 */
class S46_C15004_TreeUtilTest extends TOGoS_SimplerTest_TestCase
{
	private function text( $t ) {
		return ['classRef' => TOGoS_TS1009_Common_NodeTypes::TEXT, 'text' => $t];
	}

	private function link( $url, array $label ) {
		return ['classRef' => TOGoS_TS1009_Common_NodeTypes::LINK, 'url' => $url, 'children' => $label];
	}

	private function tree() {
		return [
			'classRef' => TOGoS_TS1009_Common_NodeTypes::DOCUMENT,
			'children' => [[
				'classRef' => TOGoS_TS1009_Common_NodeTypes::PARAGRAPH,
				'children' => [
					$this->link('javascript:evil', [$this->text('bad')]),
					$this->text(' mid '),
					$this->link('http://ok/x', [$this->text('good')]),
				],
			]],
		];
	}

	public function testMapNodesVisitsAll() {
		$count = 0;
		S46_C15004_TreeUtil::mapNodes($this->tree(), function( $n ) use ( &$count ) { $count++; return $n; });
		$this->assertEquals(7, $count, 'doc, paragraph, 2 links, 3 texts');
	}

	public function testMapNodesCanRewrite() {
		$out = S46_C15004_TreeUtil::mapNodes($this->tree(), function( $n ) {
			if( ($n['classRef'] ?? '') === TOGoS_TS1009_Common_NodeTypes::TEXT ) $n['text'] = strtoupper($n['text']);
			return $n;
		});
		$this->assertEquals('BAD', $out['children'][0]['children'][0]['children'][0]['text'], 'lower text raised');
	}

	public function testRewriteUrlsReplace() {
		$out = S46_C15004_TreeUtil::rewriteUrls($this->tree(), function( $url, $node ) {
			return $url === 'http://ok/x' ? 'https://proxied/x' : null;
		});
		$para = $out['children'][0]['children'];
		$this->assertTrue(count($para) === 3, 'stripped link became its label; mid text and kept link remain');
		$this->assertEquals('bad', $para[0]['text'], 'stripped link spliced its label inline');
		$this->assertEquals(' mid ', $para[1]['text'], 'unrelated text untouched');
		$this->assertEquals('https://proxied/x', $para[2]['url'], 'replacement url set');
	}

	public function testRewriteUrlsUntouchedStructure() {
		$untouched = S46_C15004_TreeUtil::rewriteUrls($this->tree(), function( $url, $node ) { return $url; });
		$this->assertEquals($this->tree(), $untouched, 'identity fixer is a no-op');
	}

	public function testRewriteUrlsNested() {
		$strong = ['classRef' => TOGoS_TS1009_Common_NodeTypes::STRONG,
			'children' => [$this->link('javascript:x', [$this->text('inner')])]];
		$out = S46_C15004_TreeUtil::rewriteUrls($strong, function() { return null; });
		$this->assertTrue(count($out['children']) === 1, 'nested link unwrapped');
		$this->assertEquals('inner', $out['children'][0]['text'], 'label spliced into strong');
	}
}
