<?php

/**
 * Tests for description flavor detection and HTML rendering.
 *
 * detect() (pure heuristic) and the plain/html paths are hand-rolled; the
 * markdown/org paths delegate to togos/tsoft1009, so the block-level assertions
 * here describe that emitter's real output (e.g. <section> around headings,
 * pretty-printed lists), not a hand-written format.
 *
 * @see S46_C15004_DescriptionFormatter
 */
class S46_C15004_DescriptionFormatterTest extends TOGoS_SimplerTest_TestCase
{
	private function assertContainsText( $needle, $haystack, $message = '' ) {
		$this->assertTrue(strpos($haystack, $needle) !== false,
			"$message: expected to find ".var_export($needle, true)." in ".var_export($haystack, true));
	}

	private function assertLacksText( $needle, $haystack, $message = '' ) {
		$this->assertTrue(strpos($haystack, $needle) === false,
			"$message: did not expect ".var_export($needle, true)." in ".var_export($haystack, true));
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
		// Bare emphasis is ambiguous (Markdown, Org, or neither); stay conservative.
		$this->assertEquals('text/plain',
			S46_C15004_DescriptionFormatter::detect('the *very* thin walls'), 'bare emphasis not guessed');
	}

	public function testDeclaredTypeWins() {
		// detect() would call this plain; declaring markdown must parse it rich.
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
		$this->assertContainsText('<li>one</li>', $html, 'list item');
		$this->assertContainsText('<li>two</li>', $html, 'list item');
		$this->assertContainsText('<ul>', $html, 'list start');
	}

	public function testMarkdownEmphasis() {
		$html = S46_C15004_DescriptionFormatter::toHtml('The walls are *very* thin.', 'text/markdown');
		$this->assertContainsText('<em>very</em>', $html, 'single-star emphasis');
	}

	public function testOrgHeadlineSection() {
		$html = S46_C15004_DescriptionFormatter::toHtml("* Head\nbody", 'text/org');
		$this->assertContainsText('<h1>Head</h1>', $html, 'org headline becomes heading');
		$this->assertContainsText('body', $html, 'body text kept');
	}

	public function testPipeTableRenders() {
		// The big stopgap-era win: tables were unparseable by regex.
		$html = S46_C15004_DescriptionFormatter::toHtml("| A | B |\n|---|---|\n| 1 | 2 |", 'text/markdown');
		$this->assertContainsText('<table>', $html, 'table element emitted');
		$this->assertContainsText('<td>1</td>', $html, 'cell content');
	}

	public function testMarkdownLinkSafety() {
		$html = S46_C15004_DescriptionFormatter::toHtml('[ok](http://x/y)', 'text/markdown');
		$this->assertContainsText('<a href="http://x/y">ok</a>', $html, 'safe link kept');

		$html = S46_C15004_DescriptionFormatter::toHtml('[bad](javascript:alert(1))', 'text/markdown');
		$this->assertLacksText('javascript:', $html, 'unsafe scheme dropped');
		$this->assertLacksText('<a', $html, 'anchor unwrapped entirely');
		$this->assertContainsText('bad', $html, 'label text preserved');

		$html = S46_C15004_DescriptionFormatter::toHtml('[x](data:,hi)', 'text/markdown');
		$this->assertLacksText('data:', $html, 'data: URL stripped');
		$this->assertContainsText('x', $html, 'data: link label preserved');
	}

	public function testImageRendering() {
		$html = S46_C15004_DescriptionFormatter::toHtml('![pic](http://x/y.png)', 'text/markdown');
		$this->assertContainsText('src="http://x/y.png"', $html, 'image src kept');
		$this->assertContainsText('alt="pic"', $html, 'alt text');
	}

	public function testOrgLinks() {
		$html = S46_C15004_DescriptionFormatter::toHtml('[[http://x/y][label]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">label</a>', $html, 'labeled org link');
		$html = S46_C15004_DescriptionFormatter::toHtml('[[http://x/y]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">http://x/y</a>', $html, 'bare org link');
	}

	public function testUriMediaTypeBeatsFallbackAndDetection() {
		// The data: URI's own slot is the authoritative declaration.
		$this->assertContainsText('<strong>bold</strong>', S46_C15004_DescriptionFormatter::toHtmlRef(
			'data:text/markdown,**bold**', null, 'x'), 'embedded markdown type parsed');
		$this->assertContainsText('<strong>bold</strong>', S46_C15004_DescriptionFormatter::toHtmlRef(
			'data:text/markdown,**bold**', 'text/plain', 'x'), 'embedded type outranks fallback');
		$this->assertContainsText('<strong>bold</strong>', S46_C15004_DescriptionFormatter::toHtmlRef(
			'data:,**bold**', 'text/markdown', 'x'), 'fallback (togetl:contentType) still applies to untyped refs');
		$html = S46_C15004_DescriptionFormatter::toHtmlRef('data:,**bold**', 'text/plain', 'x');
		$this->assertContainsText('**bold**', $html, 'empty slot + plain fallback keeps literal stars');
		$this->assertLacksText('<strong>', $html, 'plain fallback does not parse');
		$this->assertEquals('x', S46_C15004_DescriptionFormatter::toHtmlRef(
			'data:weird/thing,x', null, 'x'), 'unknown slot falls through to detection');
	}

	public function testSanitizeUrlPolicy() {
		$keep = ['http://a/b', 'https://a', 'mailto:x@y.z', '#frag', '/abs/path', 'rel/path.png'];
		foreach( $keep as $u ) {
			$this->assertEquals($u, S46_C15004_DescriptionFormatter::sanitizeUrl($u), "keep $u");
		}
		$drop = ['javascript:alert(1)', 'data:,hi', 'file:///etc/passwd', '//evil.example', ''];
		foreach( $drop as $u ) {
			$this->assertNull(S46_C15004_DescriptionFormatter::sanitizeUrl($u), "drop $u");
		}
	}
}
