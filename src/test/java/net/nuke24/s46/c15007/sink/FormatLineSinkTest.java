package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;

import junit.framework.TestCase;

/** The #format/shebang/%PDF sniffer over the first line (or magic). */
public class FormatLineSinkTest extends TestCase {
	private static Map<String, String> sniff(byte[] data, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new FormatLineSink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results;
	}
	
	private static byte[] utf8(String s) {
		return s.getBytes(StandardCharsets.UTF_8);
	}
	
	public void testTefFormatLine() {
		Map<String, String> r = sniff(utf8(
			"#format http://ns.nuke24.net/TEF/Formats/SyntaxV0.3\ntitle: hi\n"), 64);
		assertEquals("#format http://ns.nuke24.net/TEF/Formats/SyntaxV0.3", r.get("formatLine"));
		assertEquals("http://ns.nuke24.net/TEF/Formats/SyntaxV0.3", r.get("formatUri"));
		assertEquals(null, r.get("shebang"));
	}
	
	public void testShebang() {
		Map<String, String> r = sniff(utf8("#!/usr/bin/env deno run main.ts\n"), 3);
		assertEquals("#!/usr/bin/env deno run main.ts", r.get("shebang"));
		assertEquals(null, r.get("formatLine"));
	}
	
	public void testOrdinaryTextHasNoKeys() {
		Map<String, String> r = sniff(utf8("Just prose.\n#! later does not count\n"), 4);
		assertTrue(r.isEmpty());
	}
	
	public void testCommentSpaceIsNotFormatMarker() {
		// "# format" (hash space) and "#formatx" are not "#format ".
		assertTrue(sniff(utf8("# format nah\n"), 8).isEmpty());
		assertTrue(sniff(utf8("#formatx-no-space\n"), 8).isEmpty());
	}
	
	public void testBomIsSkipped() {
		byte[] body = utf8("#format tag:nuke24.net,2026:bommed\nrest");
		byte[] data = new byte[3 + body.length];
		data[0] = (byte) 0xEF; data[1] = (byte) 0xBB; data[2] = (byte) 0xBF;
		System.arraycopy(body, 0, data, 3, body.length);
		Map<String, String> r = sniff(data, 5);
		assertEquals("tag:nuke24.net,2026:bommed", r.get("formatUri"));
	}
	
	public void testCrlfStripped() {
		Map<String, String> r = sniff(utf8("#!/bin/sh\r\nrest\r\n"), 4);
		assertEquals("#!/bin/sh", r.get("shebang"));
	}
	
	public void testPdfMagic() {
		Map<String, String> r = sniff(utf8("%PDF-1.7\nrest of file not text really\n"), 6);
		assertEquals("1.7", r.get("pdfVersion"));
	}
	
	public void testNoNewlineWithinCapReportsNothing() {
		byte[] data = new byte[FormatLineSink.SNIFF_CAP + 100];
		Arrays.fill(data, (byte) 'x');
		data[0] = '#';
		assertTrue(sniff(data, 1000).isEmpty());
	}
	
	public void testShortStreamWithoutNewline() {
		// Under the cap with no newline: EOF itself terminates the line, so a
		// shebang file with no trailing newline still reports. (Only a
		// cap-filled unterminated "line" is treated as not-a-marker.)
		Map<String, String> r = sniff(utf8("#!short-no-newline"), 4);
		assertEquals("#!short-no-newline", r.get("shebang"));
	}
}
