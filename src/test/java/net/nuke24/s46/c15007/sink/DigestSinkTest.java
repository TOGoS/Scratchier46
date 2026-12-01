package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.hash.BitprintScheme;
import net.nuke24.s46.c15007.hash.SHA1Scheme;

/** The MessageDigest wrapper: eager update, render-and-report on EOF. */
public class DigestSinkTest extends TestCase {
	private static byte[] bytes(String s) {
		return s.getBytes(StandardCharsets.UTF_8);
	}
	
	private static void pushAll(ByteSink sink, byte[] data, int chunkSize) {
		// Push with a re-used window, exercising the buffer-reuse contract.
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			byte[] chunk = Arrays.copyOfRange(data, off, off + len);
			// Fresh array per iteration here (test data), but set() a shared view:
			window.set(chunk, 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
	}
	
	public void testResultsAbsentUntilEndMarker() {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = DigestSink.hexOf("SHA-1", "sha1", results);
		sink.accept(Optional.of(ByteSequence.of(bytes("hello"))));
		assertTrue("no result before EOF", results.isEmpty());
		sink.accept(Optional.empty());
		assertEquals(1, results.size());
	}
	
	public void testSha1HexKnownAnswer() {
		Map<String, String> results = new LinkedHashMap<String, String>();
		pushAll(DigestSink.hexOf("SHA-1", "sha1", results), bytes("abc"), 7);
		// RFC 3174 example digest.
		assertEquals("a9993e364706816aba3e25717850c26c9cd0d89d", results.get("sha1"));
	}
	
	public void testMd5OfEmptyStream() {
		Map<String, String> results = new LinkedHashMap<String, String>();
		pushAll(DigestSink.hexOf("MD5", "md5", results), new byte[0], 3);
		assertEquals("d41d8cd98f00b204e9800998ecf8427e", results.get("md5"));
	}
	
	public void testBitprintSchemeUri() {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = DigestSink.forScheme(BitprintScheme.instance, "bitprint", results);
		sink.accept(Optional.of(ByteSequence.of(bytes("Hello, world!"))));
		sink.accept(Optional.empty());
		// Known answer from nuke24.net/docs/2015/HashURNs.html.
		assertEquals(
			"urn:bitprint:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ.276TET7NAXG7FVCDQWOENOX4VABJSZ4GBV7QATQ",
			results.get("bitprint")
		);
	}
	
	public void testChunkSplittingDoesNotMatter() throws Exception {
		byte[] data = bytes("The quick brown fox jumps over the lazy dog");
		Map<String, String> whole = new LinkedHashMap<String, String>();
		Map<String, String> dribble = new LinkedHashMap<String, String>();
		pushAll(DigestSink.forScheme(SHA1Scheme.instance, "sha1", whole), data, data.length);
		pushAll(DigestSink.forScheme(SHA1Scheme.instance, "sha1", dribble), data, 1);
		assertEquals(whole.get("sha1"), dribble.get("sha1"));
		// And matches the platform digest directly.
		assertEquals(
			SHA1Scheme.instance.hashToUri(MessageDigest.getInstance("SHA-1").digest(data)),
			dribble.get("sha1")
		);
	}
	
	public void testUnknownAlgorithmIsRejectedUpFront() {
		try {
			DigestSink.hexOf("SHA-999", "nope", new LinkedHashMap<String, String>());
			fail("unknown algorithm should throw IllegalArgumentException");
		} catch (IllegalArgumentException expected) {}
	}
}
