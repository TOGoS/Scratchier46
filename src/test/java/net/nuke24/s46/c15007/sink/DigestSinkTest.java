package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Arrays;
import java.util.Optional;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.hash.BitprintDigest;
import net.nuke24.s46.c15007.util.Hex;

/** The MessageDigest wrapper: eager update, raw-bytes push on EOF. */
public class DigestSinkTest extends TestCase {
	private static byte[] bytes(String s) {
		return s.getBytes(StandardCharsets.UTF_8);
	}
	
	/** Feeds data in fixed-size windows through a fresh DigestSink. */
	private static byte[] digestOf(MessageDigest md, byte[] data, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new DigestSink(md, Predicates.SHA1_DIGEST, results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.value(Predicates.SHA1_DIGEST);
	}
	
	public void testNothingUntilEndMarker() {
		GrokResults results = new GrokResults();
		ByteSink sink = new DigestSink(new BitprintDigest(), Predicates.BITPRINT_DIGEST, results);
		sink.accept(Optional.of(ByteSequence.of(bytes("hello"))));
		assertFalse("no result before EOF", results.has(Predicates.BITPRINT_DIGEST));
		sink.accept(Optional.empty());
		assertTrue(results.has(Predicates.BITPRINT_DIGEST));
	}
	
	public void testSha1KnownAnswer() throws Exception {
		// RFC 3174 example: sha1("abc").
		byte[] got = digestOf(MessageDigest.getInstance("SHA-1"), bytes("abc"), 7);
		assertEquals("a9993e364706816aba3e25717850c26c9cd0d89d", Hex.encode(got));
	}
	
	public void testBitprintRawValueIsSha1PlusTigerTree() {
		GrokResults results = new GrokResults();
		ByteSink sink = new DigestSink(new BitprintDigest(), Predicates.BITPRINT_DIGEST, results);
		sink.accept(Optional.of(ByteSequence.of(bytes("Hello, world!"))));
		sink.accept(Optional.empty());
		byte[] raw = results.value(Predicates.BITPRINT_DIGEST);
		assertEquals(44, raw.length);
		byte[] expectedPrefix = new byte[20];
		System.arraycopy(raw, 0, expectedPrefix, 0, 20);
		assertEquals(
			"urn:sha1:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ",
			net.nuke24.s46.c15007.hash.SHA1Scheme.instance.hashToUri(expectedPrefix)
		);
	}
	
	public void testChunkSplittingDoesNotMatter() throws Exception {
		byte[] data = bytes("The quick brown fox jumps over the lazy dog");
		byte[] whole = digestOf(MessageDigest.getInstance("SHA-1"), data, data.length);
		byte[] dribble = digestOf(MessageDigest.getInstance("SHA-1"), data, 1);
		assertTrue(Arrays.equals(whole, dribble));
		assertTrue(Arrays.equals(MessageDigest.getInstance("SHA-1").digest(data), dribble));
	}
}
