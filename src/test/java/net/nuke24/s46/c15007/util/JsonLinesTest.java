package net.nuke24.s46.c15007.util;

import java.util.LinkedHashMap;
import java.util.Map;

import junit.framework.TestCase;

/** Our records are flat string maps; the encoder must keep order and escape right. */
public class JsonLinesTest extends TestCase {
	private static Map<String, String> map(String... kv) {
		Map<String, String> m = new LinkedHashMap<String, String>();
		for (int i = 0; i < kv.length; i += 2) m.put(kv[i], kv[i + 1]);
		return m;
	}
	
	public void testEmptyMap() {
		assertEquals("{}", JsonLines.encode(map()));
	}
	
	public void testOrderPreserved() {
		assertEquals("{\"b\":\"1\",\"a\":\"2\"}", JsonLines.encode(map("b", "1", "a", "2")));
	}
	
	public void testPlainEncoding() {
		assertEquals("{\"file\":\"x.txt\",\"bitprint\":\"urn:bitprint:ABC\"}",
			JsonLines.encode(map("file", "x.txt", "bitprint", "urn:bitprint:ABC")));
	}
	
	public void testEscapes() {
		assertEquals("{\"k\":\"a\\\"b\"}", JsonLines.encode(map("k", "a\"b")));
		assertEquals("{\"k\":\"a\\\\b\"}", JsonLines.encode(map("k", "a\\b")));
		assertEquals("{\"k\":\"a\\nb\"}", JsonLines.encode(map("k", "a\nb")));
		assertEquals("{\"k\":\"a\\tb\"}", JsonLines.encode(map("k", "a\tb")));
		assertEquals("{\"k\":\"a\\u0000b\"}", JsonLines.encode(map("k", "a\0b")));
		assertEquals("{\"k\":\"a\\u007fb\"}", JsonLines.encode(map("k", "a\u007fb")));
	}
	
	public void testUnicodePassesThrough() {
		// JSON permits raw non-ASCII in UTF-8 output; we don't backslash-u escape it.
		assertEquals("{\"k\":\"caf\u00e9 \u2603\"}", JsonLines.encode(map("k", "caf\u00e9 \u2603")));
	}
}
