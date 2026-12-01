package net.nuke24.s46.c15007.sink;

import java.util.Arrays;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResultKey;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;

/** Leading/trailing fixed-window sinks push byte[] values. */
public class FirstLastBytesSinkTest extends TestCase {
	private static byte[] pseudoRandom(int n, long seed) {
		byte[] d = new byte[n];
		new Random(seed).nextBytes(d);
		return d;
	}
	
	private static byte[] firstOf(byte[] data, int n, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new FirstBytesSink(n, Predicates.FIRST_16_BYTES, results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.value(Predicates.FIRST_16_BYTES);
	}
	
	private static byte[] lastOf(byte[] data, int n, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new LastBytesSink(n, Predicates.LAST_16_BYTES, results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.value(Predicates.LAST_16_BYTES);
	}
	
	public void testFirstShortStream() {
		byte[] data = {1, 2, 3};
		assertTrue(Arrays.equals(data, firstOf(data, 16, 4)));
	}
	
	public void testFirstExactlyN() {
		byte[] data = pseudoRandom(16, 1);
		assertTrue(Arrays.equals(data, firstOf(data, 16, 16)));
	}
	
	public void testFirstAcrossTinyChunks() {
		byte[] data = pseudoRandom(100, 2);
		byte[] expected = Arrays.copyOfRange(data, 0, 16);
		assertTrue(Arrays.equals(expected, firstOf(data, 16, 1)));
		assertTrue(Arrays.equals(expected, firstOf(data, 16, 7)));
		assertTrue(Arrays.equals(expected, firstOf(data, 16, 1000)));
	}
	
	public void testLastShortStream() {
		byte[] data = {9, 8, 7};
		assertTrue(Arrays.equals(data, lastOf(data, 16, 2)));
	}
	
	public void testLastAcrossChunkSizes() {
		byte[] data = pseudoRandom(5000, 3);
		byte[] expected = Arrays.copyOfRange(data, data.length - 16, data.length);
		for (int chunk : new int[] {1, 2, 3, 15, 16, 17, 64, 4999, 5000, 9999}) {
			assertTrue("chunk " + chunk, Arrays.equals(expected, lastOf(data, 16, chunk)));
		}
	}
	
	public void testRingWrapAroundOrdering() {
		byte[] data = {1, 2, 3, 4, 5, 6, 7, 8, 9, 10};
		byte[] expected = {7, 8, 9, 10};
		assertTrue(Arrays.equals(expected, lastOf(data, 4, 3)));
		assertTrue(Arrays.equals(expected, lastOf(data, 4, 1)));
		assertTrue(Arrays.equals(expected, lastOf(data, 4, 10)));
	}
	
	public void testChunkBiggerThanRing() {
		byte[] data = pseudoRandom(200, 4);
		byte[] expected = Arrays.copyOfRange(data, 184, 200);
		assertTrue(Arrays.equals(expected, lastOf(data, 16, 200)));
		assertTrue(Arrays.equals(expected, lastOf(data, 16, 101)));
	}
	
	public void testN1() {
		byte[] data = {0x11, 0x22, (byte) 0xAB};
		assertTrue(Arrays.equals(new byte[] {0x11}, firstOf(data, 1, 1)));
		assertTrue(Arrays.equals(new byte[] {(byte) 0xAB}, lastOf(data, 1, 2)));
	}
	
	public void testLastRejectsNonPositiveN() {
		try {
			new LastBytesSink(0, Predicates.LAST_16_BYTES, new GrokResults());
			fail("n=0 should throw");
		} catch (IllegalArgumentException expected) {}
	}
}
