package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;

import junit.framework.TestCase;

/** x-git-object blob hashes; vectors from nuke24.net/docs/2014/GitObjectURIScheme.html. */
public class GitObjectSinkTest extends TestCase {
	private static String scan(byte[] data, long declaredSize, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new GitObjectSink(new FileContext(null, declaredSize), results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(java.util.Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.get("gitObjectUri");
	}
	
	private static byte[] ascii(String s) {
		return s.getBytes(StandardCharsets.US_ASCII);
	}
	
	public void testEmptyBlob() {
		assertEquals("x-git-object:e69de29bb2d1d6434b8b29ae775ad8c2e48c5391", scan(new byte[0], 0, 8));
	}
	
	public void testHelloWorld() {
		assertEquals("x-git-object:5dd01c177f5d7d1be5346a5bc18a569a7410c2ef", scan(ascii("Hello, world!"), 13, 13));
		assertEquals("x-git-object:5dd01c177f5d7d1be5346a5bc18a569a7410c2ef", scan(ascii("Hello, world!"), 13, 1));
	}
	
	public void testHelloWorldWithNewline() {
		assertEquals("x-git-object:af5626b4a114abcb82d63db7c8082c3c4756e51b", scan(ascii("Hello, world!\n"), 14, 4));
	}
	
	public void testUnknownSizeReportsNothing() {
		assertEquals(null, scan(ascii("whatever"), -1, 3));
	}
	
	public void testSizeMismatchReportsNothingRatherThanWrongHash() {
		// stat lied (file shrank/grew mid-scan): silence, not garbage.
		assertEquals(null, scan(ascii("Hello, world!"), 14, 5));
		assertEquals(null, scan(ascii("Hello, world!"), 12, 5));
	}
}
