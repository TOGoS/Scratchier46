package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;

/** CRC-32 sink vs the check value and the platform CRC32 oracle. */
public class Crc32SinkTest extends TestCase {
	static String crc32Of(byte[] data, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new Crc32Sink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.get("crc32");
	}
	
	public void testCheckValue() {
		// The standard check string, per the CRC-32 spec family.
		byte[] data = "123456789".getBytes(StandardCharsets.US_ASCII);
		assertEquals("cbf43926", crc32Of(data, 9));
	}
	
	public void testEmptyStream() {
		assertEquals("00000000", crc32Of(new byte[0], 4));
	}
	
	public void testChunkSplittingDoesNotMatter() {
		byte[] data = new byte[5000];
		new Random(11L).nextBytes(data);
		java.util.zip.CRC32 oracle = new java.util.zip.CRC32();
		oracle.update(data);
		String expected = String.format("%08x", oracle.getValue());
		assertEquals(expected, crc32Of(data, 1));
		assertEquals(expected, crc32Of(data, 333));
		assertEquals(expected, crc32Of(data, data.length));
	}
}
