package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;

import junit.framework.TestCase;

/** GIF/BMP/JPEG dimension extraction, including adversarial byte placement. */
public class ImageDimensionsSinkTest extends TestCase {
	private static Map<String, String> scan(byte[] data, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new ImageDimensionsSink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results;
	}
	
	private static byte[] b(int... vals) {
		byte[] out = new byte[vals.length];
		for (int i = 0; i < vals.length; i++) out[i] = (byte) vals[i];
		return out;
	}
	
	private static byte[] cat(byte[]... parts) {
		int total = 0;
		for (byte[] p : parts) total += p.length;
		byte[] out = new byte[total];
		int at = 0;
		for (byte[] p : parts) { System.arraycopy(p, 0, out, at, p.length); at += p.length; }
		return out;
	}
	
	// ---- GIF ----
	
	public void testGif89a() {
		byte[] data = cat("GIF89a".getBytes(StandardCharsets.US_ASCII), b(0x80, 0x02, 0xe0, 0x01), new byte[64]);
		Map<String, String> r = scan(data, 4096);
		assertEquals("gif", r.get("imageFormat"));
		assertEquals("640", r.get("width"));   // LE 0x0280
		assertEquals("480", r.get("height"));  // LE 0x01E0
		assertEquals(r, scan(data, 1));        // dribble parity
	}
	
	public void testGif87aAlso() {
		byte[] data = cat("GIF87a".getBytes(StandardCharsets.US_ASCII), b(1, 0, 2, 0), new byte[10]);
		Map<String, String> r = scan(data, 3);
		assertEquals("gif", r.get("imageFormat"));
		assertEquals("1", r.get("width"));
		assertEquals("2", r.get("height"));
	}
	
	public void testGifishButWrongMagic() {
		byte[] data = cat("GIF80a".getBytes(StandardCharsets.US_ASCII), b(1, 0, 2, 0), new byte[30]);
		assertTrue(scan(data, 4).isEmpty());
	}
	
	// ---- BMP ----
	
	public void testBmpInfoHeader() {
		byte[] data = new byte[100];
		data[0] = 'B'; data[1] = 'M';
		putLe32(data, 14, 40);               // BITMAPINFOHEADER
		putLe32(data, 18, 1234);             // width
		putLe32(data, 22, 567);              // height
		Map<String, String> r = scan(data, 9);
		assertEquals("bmp", r.get("imageFormat"));
		assertEquals("1234", r.get("width"));
		assertEquals("567", r.get("height"));
	}
	
	public void testBmpCoreHeader() {
		byte[] data = new byte[100];
		data[0] = 'B'; data[1] = 'M';
		putLe32(data, 14, 12);               // classic BITMAPCOREHEADER: 16-bit dims
		putLe16(data, 18, 320);
		putLe16(data, 20, 200);
		Map<String, String> r = scan(data, 13);
		assertEquals("bmp", r.get("imageFormat"));
		assertEquals("320", r.get("width"));
		assertEquals("200", r.get("height"));
	}
	
	public void testBmpUnknownDibSizeGivesNothing() {
		byte[] data = new byte[100];
		data[0] = 'B'; data[1] = 'M';
		putLe32(data, 14, 8);                // neither 12 nor >= 40 (my first attempt, 99, is >=40 -- a bad vector)
		Map<String, String> r = scan(data, 7);
		assertTrue(r.toString(), r.isEmpty());
	}
	
	// ---- JPEG ----
	
	public void testJpegBasic() {
		byte[] data = cat(
			b(0xFF, 0xD8),                                     // SOI
			b(0xFF, 0xE0, 0x00, 0x10), new byte[14],           // APP0, len 16 -> 14 payload
			b(0xFF, 0xC0, 0x00, 0x11, 0x08, 0x01, 0x2C, 0x01, 0x90), // SOF0: h=300 w=400
			new byte[50]
		);
		Map<String, String> r = scan(data, 4096);
		assertEquals("jpeg", r.get("imageFormat"));
		assertEquals("400", r.get("width"));
		assertEquals("300", r.get("height"));
		assertEquals(r, scan(data, 1));
	}
	
	public void testJpegFillBytesAndLongSegments() {
		byte[] data = cat(
			b(0xFF, 0xD8),
			b(0xFF, 0xE1, 0x00, 0x80), new byte[126],          // APP1 len=128 -> 126 payload bytes
			b(0xFF, 0xFF, 0xFE, 0x00, 0x04, 'h', 'i'),         // FF fill, then COM len=4 (2 payload bytes)
			b(0xFF, 0xC2, 0x00, 0x0D, 0x08, 0x00, 0x10, 0x00, 0x20),
			b(0xFF, 0xD9)
		);
		Map<String, String> r = scan(data, 60);
		assertEquals("jpeg", r.get("imageFormat"));
		assertEquals("32", r.get("width"));
		assertEquals("16", r.get("height"));
	}
	
	public void testFfByteInsideSofDimensionsNotMistakenForMarker() {
		// width 0xFFF0: the FFFFF0 pair arrives mid-SOF-collection; a naive
		// scanner would break out of collection on 0xFF.
		byte[] data = cat(
			b(0xFF, 0xD8),
			b(0xFF, 0xC0, 0x00, 0x0D, 0x08, 0x01, 0x00, 0xFF, 0xF0),
			b(0xFF, 0xD9)
		);
		Map<String, String> r = scan(data, 5);
		assertEquals("65520", r.get("width"));
		assertEquals("256", r.get("height"));
	}
	
	public void testJpegEoiWithoutSofGivesNothing() {
		byte[] data = cat(b(0xFF, 0xD8), b(0xFF, 0xDB, 0x00, 0x05, 1, 2, 3), b(0xFF, 0xD9), new byte[20]);
		assertTrue(scan(data, 4).isEmpty());
	}
	
	public void testMalformedSegmentLengthStopsInsteadOfWandering() {
		byte[] data = cat(b(0xFF, 0xD8), b(0xFF, 0xE0, 0x00, 0x01), new byte[200]); // len < 2
		Map<String, String> r = scan(data, 40);
		assertTrue(r.isEmpty()); // and we simply stopped
	}
	
	public void testPngIsIgnoredHere() {
		byte[] png = cat(b(0x89, 'P', 'N', 'G', 0x0D, 0x0A, 0x1A, 0x0A), new byte[100]);
		assertTrue(scan(png, 16).isEmpty());
	}
	
	public void testRandomBytesQuicklyGivesUp() {
		byte[] data = new byte[1000];
		new java.util.Random(9L).nextBytes(data);
		Map<String, String> r = scan(data, 64);
		assertTrue(r.isEmpty());
	}
	
	private static void putLe16(byte[] a, int off, int v) {
		a[off] = (byte) v; a[off + 1] = (byte) (v >>> 8);
	}
	
	private static void putLe32(byte[] a, int off, int v) {
		a[off] = (byte) v; a[off + 1] = (byte) (v >>> 8);
		a[off + 2] = (byte) (v >>> 16); a[off + 3] = (byte) (v >>> 24);
	}
}
