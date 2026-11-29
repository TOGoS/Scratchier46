<?php

/**
 * Pure tests for the description flavor detection and HTML rendering stopgap.
 *
 * @see S46_C15004_DescriptionFormatter
 */
class S46_C15004_DescriptionFormatterTest extends TOGoS_SimplerTest_TestCase
{
	private function assertContainsText( $needle, $haystack, $message = '' ) {
		$this->assertTrue(strpos($haystack, $needle) !== false,
			"$message: expected to find ".var_export($needle, true)." in ".var_export($haystack, true));
	}

	public function testDetectHtml() {
		$this->assertEquals('text/html',
			S46_C15004_DescriptionFormatter::detect('<p>hi</p>'), 'leading angle bracket');
	}

	public function testDetectOrg() {
		$this->assertEquals('text/org',
			S46_C15004_DescriptionFormatter::detect("* Heading\nbody"), 'org headline');
		$this->assertEquals('text/org',
			S46_C15004_DescriptionFormatter::detect('see [[file:x][this]]'), 'org link syntax');
	}

	public function testDetectMarkdown() {
		$this->assertEquals('text/markdown',
			S46_C15004_DescriptionFormatter::detect('# Heading'), 'hash headline');
		$this->assertEquals('text/markdown',
			S46_C15004_DescriptionFormatter::detect('![alt](http://x/y.png)'), 'image syntax');
	}

	public function testDetectPlainFallback() {
		$this->assertEquals('text/plain',
			S46_C15004_DescriptionFormatter::detect('a simple square block'), 'prose stays plain');
		$this->assertEquals('text/plain',
			S46_C15004_DescriptionFormatter::detect(''), 'empty is plain');
	}

	public function testDeclaredTypeWins() {
		$this->assertContainsText('<strong>bold</strong>',
			S46_C15004_DescriptionFormatter::toHtml('**bold**', 'text/markdown'),
			'declared markdown renders');
		$this->assertContainsText('&lt;script&gt;',
			S46_C15004_DescriptionFormatter::toHtml('<script>', 'text/plain'),
			'declared plain escapes the html');
	}

	public function testPlainEscapesAndBreaks() {
		$this->assertEquals('a&lt;b<br>'."\nc",
			S46_C15004_DescriptionFormatter::toHtml("a<b\nc", 'text/plain'),
			'escaped with line breaks');
	}

	public function testHtmlPassthrough() {
		$this->assertEquals('<b>hi</b>',
			S46_C15004_DescriptionFormatter::toHtml('<b>hi</b>', 'text/html'),
			'declared html passes through (TODO: sanitize)');
	}

	public function testMarkdownBlocks() {
		$html = S46_C15004_DescriptionFormatter::toHtml("# T\n- one\n- two", 'text/markdown');
		$this->assertContainsText('<h1>T</h1>', $html, 'heading');
		$this->assertContainsText('<ul><li>one</li><li>two</li></ul>', $html, 'list');
		$html = S46_C15004_DescriptionFormatter::toHtml('The walls are *very* thin.', 'text/markdown');
		$this->assertContainsText('<em>very</em>', $html, 'emphasis');
	}

	public function testMarkdownLinkSafety() {
		$html = S46_C15004_DescriptionFormatter::toHtml('[ok](http://x/y)', 'text/markdown');
		$this->assertContainsText('<a href="http://x/y">ok</a>', $html, 'safe link kept');
		$html = S46_C15004_DescriptionFormatter::toHtml('[bad](javascript:alert(1))', 'text/markdown');
		$this->assertContainsText('>bad<', $html, 'label survives');
		$this->assertFalse(strpos($html, 'javascript:') !== false, 'unsafe scheme dropped');
	}

	public function testOrgLink() {
		$html = S46_C15004_DescriptionFormatter::toHtml('[[http://x/y][label]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">label</a>', $html, 'labeled org link');
		$html = S46_C15004_DescriptionFormatter::toHtml('[[http://x/y]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">http://x/y</a>', $html, 'bare org link');
	}
}
