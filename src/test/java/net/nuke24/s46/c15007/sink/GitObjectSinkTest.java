package net.nuke24.s46.c15007.sink;

import java.net.URI;
import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.Optional;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.grok.ScanContext;
import net.nuke24.s46.c15007.util.Hex;

/** x-git-object raw-digest values; hex vectors from nuke24.net/docs/2014/GitObjectURIScheme.html. */
public class GitObjectSinkTest extends TestCase {
	private static String scanHex(byte[] data, long declaredSize, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new GitObjectSink(new ScanContext(URI.create("data:,"), declaredSize), results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		byte[] raw = results.value(Predicates.GIT_OBJECT_DIGEST);
		return raw == null ? null : Hex.encode(raw);
	}
	
	private static byte[] ascii(String s) {
		return s.getBytes(StandardCharsets.US_ASCII);
	}
	
	public void testEmptyBlob() {
		assertEquals("e69de29bb2d1d6434b8b29ae775ad8c2e48c5391", scanHex(new byte[0], 0, 8));
	}
	
	public void testHelloWorld() {
		assertEquals("5dd01c177f5d7d1be5346a5bc18a569a7410c2ef", scanHex(ascii("Hello, world!"), 13, 13));
		assertEquals("5dd01c177f5d7d1be5346a5bc18a569a7410c2ef", scanHex(ascii("Hello, world!"), 13, 1));
	}
	
	public void testHelloWorldWithNewline() {
		assertEquals("af5626b4a114abcb82d63db7c8082c3c4756e51b", scanHex(ascii("Hello, world!\n"), 14, 4));
	}
	
	public void testUnknownSizeReportsNothing() {
		assertEquals(null, scanHex(ascii("whatever"), -1, 3));
	}
	
	public void testSizeMismatchReportsNothingRatherThanWrongHash() {
		// stat lied (file shrank/grew mid-scan): silence, not garbage.
		assertEquals(null, scanHex(ascii("Hello, world!"), 14, 5));
		assertEquals(null, scanHex(ascii("Hello, world!"), 12, 5));
	}
}
