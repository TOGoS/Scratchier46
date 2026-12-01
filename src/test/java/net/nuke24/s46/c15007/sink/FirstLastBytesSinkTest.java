package net.nuke24.s46.c15007.sink;

import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.util.Hex;

/** Leading/trailing fixed-window sinks, ring-buffer and chunk-boundary focused. */
public class FirstLastBytesSinkTest extends TestCase {
	private static byte[] pseudoRandom(int n, long seed) {
		byte[] d = new byte[n];
		new Random(seed).nextBytes(d);
		return d;
	}
	
	private static String feed(ByteSink sink, byte[] data, int chunkSize) {
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return null;
	}
	
	private static String firstOf(byte[] data, int n, int chunkSize) {
		Map<String, String> r = new LinkedHashMap<String, String>();
		feed(new FirstBytesSink(n, "head", r), data, chunkSize);
		return r.get("head");
	}
	
	private static String lastOf(byte[] data, int n, int chunkSize) {
		Map<String, String> r = new LinkedHashMap<String, String>();
		feed(new LastBytesSink(n, "tail", r), data, chunkSize);
		return r.get("tail");
	}
	
	public void testFirstShortStream() {
		byte[] data = {1, 2, 3};
		assertEquals("010203", firstOf(data, 16, 4));
	}
	
	public void testFirstExactlyN() {
		byte[] data = pseudoRandom(16, 1);
		assertEquals(Hex.encode(data), firstOf(data, 16, 16));
	}
	
	public void testFirstAcrossTinyChunks() {
		byte[] data = pseudoRandom(100, 2);
		String expected = Hex.encode(Arrays.copyOfRange(data, 0, 16));
		assertEquals(expected, firstOf(data, 16, 1));
		assertEquals(expected, firstOf(data, 16, 7));
		assertEquals(expected, firstOf(data, 16, 1000));
	}
	
	public void testLastShortStream() {
		byte[] data = {9, 8, 7};
		assertEquals("090807", lastOf(data, 16, 2));
	}
	
	public void testLastAcrossChunkSizes() {
		byte[] data = pseudoRandom(5000, 3);
		String expected = Hex.encode(Arrays.copyOfRange(data, data.length - 16, data.length));
		for (int chunk : new int[] {1, 2, 3, 15, 16, 17, 64, 4999, 5000, 9999}) {
			assertEquals("chunk " + chunk, expected, lastOf(data, 16, chunk));
		}
	}
	
	public void testRingWrapAroundOrdering() {
		// n=4, data = 1..10: last 4 = 7,8,9,a
		byte[] data = {1, 2, 3, 4, 5, 6, 7, 8, 9, 10};
		assertEquals("0708090a", lastOf(data, 4, 3));
		assertEquals("0708090a", lastOf(data, 4, 1));
		assertEquals("0708090a", lastOf(data, 4, 10)); // single chunk, skip path
	}
	
	public void testChunkBiggerThanRing() {
		byte[] data = pseudoRandom(200, 4);
		String expected = Hex.encode(Arrays.copyOfRange(data, 184, 200));
		assertEquals(expected, lastOf(data, 16, 200)); // one huge chunk
		assertEquals(expected, lastOf(data, 16, 101)); // 101-byte chunk: skip path
	}
	
	public void testN1() {
		byte[] data = {0x11, 0x22, (byte) 0xAB};
		assertEquals("11", firstOf(data, 1, 1));
		assertEquals("ab", lastOf(data, 1, 2));
	}
	
	public void testLastRejectsNonPositiveN() {
		try {
			new LastBytesSink(0, "x", new LinkedHashMap<String, String>());
			fail("n=0 should throw");
		} catch (IllegalArgumentException expected) {}
	}
}
