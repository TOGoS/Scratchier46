package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;

/** CRC-32 sink pushes the unsigned numeric value, not a rendering. */
public class Crc32SinkTest extends TestCase {
	static long crc32Of(byte[] data, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new Crc32Sink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.value(Predicates.CRC32);
	}
	
	public void testCheckValue() {
		byte[] data = "123456789".getBytes(StandardCharsets.US_ASCII);
		assertEquals(0xcbf43926L, crc32Of(data, 9));
	}
	
	public void testEmptyStream() {
		assertEquals(0L, crc32Of(new byte[0], 4));
	}
	
	public void testChunkSplittingDoesNotMatter() {
		byte[] data = new byte[5000];
		new Random(11L).nextBytes(data);
		java.util.zip.CRC32 oracle = new java.util.zip.CRC32();
		oracle.update(data);
		long expected = oracle.getValue();
		assertEquals(expected, crc32Of(data, 1));
		assertEquals(expected, crc32Of(data, 333));
		assertEquals(expected, crc32Of(data, data.length));
	}
}
