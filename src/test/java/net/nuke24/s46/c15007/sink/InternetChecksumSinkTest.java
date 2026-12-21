package net.nuke24.s46.c15007.sink;

import java.util.Arrays;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;

/** RFC 1071 internet checksum, pushed as an Integer in [0, 65535]. */
public class InternetChecksumSinkTest extends TestCase {
	static int inetOf(byte[] data, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new InternetChecksumSink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.value(Predicates.INET_CHECKSUM);
	}
	
	private static byte[] bytes(int... vals) {
		byte[] b = new byte[vals.length];
		for (int i = 0; i < vals.length; i++) b[i] = (byte) vals[i];
		return b;
	}
	
	public void testHandWorkedVectors() {
		// words 0x0001 + 0x0002 = 3; ~3 = 0xFFFC
		assertEquals(0xFFFC, inetOf(bytes(0x00, 0x01, 0x00, 0x02), 4));
		// single odd byte zero-padded low: 0x1200 -> ~ = 0xEDFF
		assertEquals(0xEDFF, inetOf(bytes(0x12), 4));
		// empty: sum 0 -> ~0 = 0xFFFF
		assertEquals(0xFFFF, inetOf(new byte[0], 4));
	}
	
	public void testCarryFolding() {
		// 0xFFFF * 3 = 0x2FFFD -> fold -> 0xFFFF -> ~ = 0x0000
		// (one's-complement "-0" arithmetic)
		assertEquals(0x0000, inetOf(bytes(0xFF, 0xFF, 0xFF, 0xFF, 0xFF, 0xFF), 6));
	}
	
	public void testWordSplitAcrossChunksMatchesWholePush() {
		byte[] data = bytes(0xDE, 0xAD, 0xBE, 0xEF, 0x01);
		assertEquals(inetOf(data, data.length), inetOf(data, 1));
		assertEquals(inetOf(data, data.length), inetOf(data, 3));
	}
	
	public void testAppendChecksumVerifiesToZero() {
		byte[] data = new byte[1000]; // even length so data+cksum stays aligned
		new Random(5L).nextBytes(data);
		int ck = inetOf(data, 64);
		byte[] withChecksum = Arrays.copyOf(data, data.length + 2);
		withChecksum[data.length] = (byte) (ck >>> 8);
		withChecksum[data.length + 1] = (byte) ck;
		assertEquals(0, inetOf(withChecksum, 7));
	}
	
	public void testRandomAgainstOneShot() {
		for (int seed = 0; seed < 5; seed++) {
			byte[] data = new byte[seed * 977];
			new Random(seed).nextBytes(data);
			long sum = 0;
			for (int i = 0; i + 1 < data.length; i += 2) sum += (data[i] & 0xFF) << 8 | data[i + 1] & 0xFF;
			if ((data.length & 1) == 1) sum += (data[data.length - 1] & 0xFF) << 8;
			while ((sum >>> 16) != 0) sum = (sum & 0xFFFF) + (sum >>> 16);
			int expected = (int) (~sum & 0xFFFF);
			assertEquals("seed " + seed, expected, inetOf(data, 60));
		}
	}
}
