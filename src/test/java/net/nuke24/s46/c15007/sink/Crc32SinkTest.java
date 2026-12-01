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
	private static String of(
		java.util.function.Function<Map<String, String>, ByteSink> sinkFactory,
		String key,
		byte[] data,
		int chunkSize
	) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = sinkFactory.apply(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results.get(key);
	}
	
	static String crc32Of(byte[] data, int chunkSize) {
		return of(Crc32Sink::crc32Hex, "crc32Hex", data, chunkSize);
	}
	
	static String sfvOf(byte[] data, int chunkSize) {
		return of(Crc32Sink::sfv, "sfv", data, chunkSize);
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
	
	// ---- SFV (QuickSFV et al.): same CRC-32 value, signed-decimal variant ----
	// (Classic .sfv files carry the crc32 in lowercase hex -- that's the
	// `crc32` property verbatim; some writers emit signed decimal, which is
	// what the `sfv` key provides. Values cross-checked against python zlib.)
	
	public void testSfvSignedDecimalCheckValue() {
		byte[] data = "123456789".getBytes(StandardCharsets.US_ASCII);
		assertEquals("-873187034", sfvOf(data, 9));
	}
	
	public void testSfvSignedDecimalKnownValues() {
		// Cross-checked with python zlib:
		//   crc32(4 zero bytes) = 0x2144df1c -> signed +558161692
		//   crc32("aaaaaaaa")    = 0xbf848046 -> signed -1081835450
		assertEquals("558161692", sfvOf(new byte[4], 4));
		assertEquals("-1081835450", sfvOf("aaaaaaaa".getBytes(StandardCharsets.US_ASCII), 3));
	}
	
	public void testSfvAndHexAreSameValueTwoRenderings() {
		byte[] data = new byte[1234];
		new Random(77L).nextBytes(data);
		long unsigned = Long.parseLong(crc32Of(data, 16), 16);
		String signed = sfvOf(data, 16);
		assertEquals(String.valueOf((int) unsigned), signed);
	}
}
