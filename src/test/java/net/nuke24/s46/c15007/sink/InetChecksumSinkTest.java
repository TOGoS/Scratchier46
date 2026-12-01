package net.nuke24.s46.c15007.sink;

import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;

/** RFC 1071 internet checksum, including the odd-tail and word-alignment cases. */
public class InetChecksumSinkTest extends TestCase {
	static String inetOf(byte[] data, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new InetChecksumSink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.get("inetChecksumHex");
	}
	
	private static byte[] bytes(int... vals) {
		byte[] b = new byte[vals.length];
		for (int i = 0; i < vals.length; i++) b[i] = (byte) vals[i];
		return b;
	}
	
	public void testHandWorkedVectors() {
		// words 0x0001 + 0x0002 = 3; ~3 = 0xFFFC
		assertEquals("fffc", inetOf(bytes(0x00, 0x01, 0x00, 0x02), 4));
		// single odd byte zero-padded low: 0x1200 -> ~ = 0xEDFF
		assertEquals("edff", inetOf(bytes(0x12), 4));
		// empty: sum 0 -> ~0 = 0xFFFF
		assertEquals("ffff", inetOf(new byte[0], 4));
	}
	
	public void testCarryFolding() {
		// 0xFFFF + 0xFFFF + 0xFFFF = 0x2FFFD -> fold -> 0xFFFF -> ~ = 0x0000.
		// (One's complement arithmetic: 0xFFFF is "-0", so three of them sum
		// to "-0" again.)
		assertEquals("0000", inetOf(bytes(0xFF, 0xFF, 0xFF, 0xFF, 0xFF, 0xFF), 6));
	}
	
	public void testWordSplitAcrossChunksMatchesWholePush() {
		byte[] data = bytes(0xDE, 0xAD, 0xBE, 0xEF, 0x01);
		assertEquals(inetOf(data, data.length), inetOf(data, 1)); // odd tail lands mid-stream here
		assertEquals(inetOf(data, data.length), inetOf(data, 3));
	}
	
	public void testAppendChecksumVerifiesToZero() {
		byte[] data = new byte[1000]; // even length, so data+checksum stays aligned
		new Random(5L).nextBytes(data);
		String hex = inetOf(data, 64);
		byte[] withChecksum = Arrays.copyOf(data, data.length + 2);
		withChecksum[data.length] = (byte) Integer.parseInt(hex.substring(0, 2), 16);
		withChecksum[data.length + 1] = (byte) Integer.parseInt(hex.substring(2, 4), 16);
		// Receiver-side property: checksum of (data + appended checksum) is 0x0000.
		assertEquals("0000", inetOf(withChecksum, 7));
	}
	
	public void testRandomAgainstOneShot() {
		for (int seed = 0; seed < 5; seed++) {
			byte[] data = new byte[seed * 977];
			new Random(seed).nextBytes(data);
			// Independent reimplementation, deliberately naive.
			long sum = 0;
			for (int i = 0; i + 1 < data.length; i += 2) sum += (data[i] & 0xFF) << 8 | data[i + 1] & 0xFF;
			if ((data.length & 1) == 1) sum += (data[data.length - 1] & 0xFF) << 8;
			while ((sum >>> 16) != 0) sum = (sum & 0xFFFF) + (sum >>> 16);
			String expected = String.format("%04x", (~sum) & 0xFFFF);
			assertEquals("seed " + seed, expected, inetOf(data, 60));
		}
	}
}
