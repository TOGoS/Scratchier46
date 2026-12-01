package net.nuke24.s46.c15007.sink;

import java.io.ByteArrayOutputStream;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Optional;
import java.util.zip.CRC32;
import java.util.zip.Deflater;

import junit.framework.TestCase;

/** The PNG chunk-walker: IHDR dims, tEXt/zTXt/iTXt comments, robustness. */
public class PngSinkTest extends TestCase {
	// -- PNG construction helpers (real CRCs, because honesty tests parsing) --
	
	private static final byte[] SIGNATURE = {(byte) 0x89, 'P', 'N', 'G', '\r', '\n', 0x1A, '\n'};
	
	private static byte[] chunk(String type, byte[] data) {
		byte[] typeBytes = type.getBytes(StandardCharsets.US_ASCII);
		byte[] out = new byte[4 + 4 + data.length + 4];
		int len = data.length;
		out[0] = (byte) (len >>> 24); out[1] = (byte) (len >>> 16);
		out[2] = (byte) (len >>> 8); out[3] = (byte) len;
		System.arraycopy(typeBytes, 0, out, 4, 4);
		System.arraycopy(data, 0, out, 8, len);
		CRC32 crc = new CRC32();
		crc.update(typeBytes, 0, 4);
		crc.update(data, 0, len);
		long c = crc.getValue();
		out[out.length - 4] = (byte) (c >>> 24); out[out.length - 3] = (byte) (c >>> 16);
		out[out.length - 2] = (byte) (c >>> 8); out[out.length - 1] = (byte) c;
		return out;
	}
	
	private static byte[] ihdr(int width, int height) {
		byte[] d = new byte[13];
		d[0] = (byte) (width >>> 24); d[1] = (byte) (width >>> 16); d[2] = (byte) (width >>> 8); d[3] = (byte) width;
		d[4] = (byte) (height >>> 24); d[5] = (byte) (height >>> 16); d[6] = (byte) (height >>> 8); d[7] = (byte) height;
		d[8] = 8;  // bit depth
		d[9] = 2;  // color type RGB
		return d;
	}
	
	private static byte[] ascii(String s) {
		return s.getBytes(StandardCharsets.US_ASCII);
	}
	
	private static byte[] concat(List<byte[]> parts) {
		ByteArrayOutputStream out = new ByteArrayOutputStream();
		for (byte[] p : parts) out.write(p, 0, p.length);
		return out.toByteArray();
	}
	
	private static Map<String, String> scan(byte[] png, int chunkSize) {
		Map<String, String> results = new LinkedHashMap<String, String>();
		ByteSink sink = new PngSink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < png.length; off += chunkSize) {
			int len = Math.min(chunkSize, png.length - off);
			window.set(Arrays.copyOfRange(png, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results;
	}
	
	// -- tests --
	
	public void testNonPngProducesNothing() {
		assertTrue(scan(ascii("RIFFjunkjunknot a png at all, is it?"), 4).isEmpty());
	}
	
	public void testTruncatedSignatureProducesNothing() {
		assertTrue(scan(Arrays.copyOf(SIGNATURE, 5), 4).isEmpty());
	}
	
	public void testIhdrDimensions() {
		byte[] png = concat(Arrays.asList(SIGNATURE, chunk("IHDR", ihdr(640, 480)), chunk("IEND", new byte[0])));
		Map<String, String> r = scan(png, 4096);
		assertEquals("png", r.get("imageFormat"));
		assertEquals("640px,480px", r.get("imageDimensions"));
	}
	
	public void testTextComment() {
		byte[] png = concat(Arrays.asList(
			SIGNATURE,
			chunk("IHDR", ihdr(2, 3)),
			chunk("tEXt", concat(Arrays.asList(ascii("Comment"), new byte[] {0}, ascii("made by tests")))),
			chunk("tEXt", concat(Arrays.asList(ascii("Author"), new byte[] {0}, ascii("Spiker Qwen")))),
			chunk("IEND", new byte[0])
		));
		Map<String, String> r = scan(png, 7);
		assertEquals("made by tests", r.get("pngComment"));
		assertEquals("made by tests", r.get("pngText.Comment"));
		assertEquals("Spiker Qwen", r.get("pngText.Author"));
		assertEquals("2px,3px", r.get("imageDimensions"));
	}
	
	public void testZtxInflates() {
		byte[] text = ascii("compressed comment, hello");
		ByteArrayOutputStream deflated = new ByteArrayOutputStream();
		Deflater deflater = new Deflater();
		deflater.setInput(text);
		deflater.finish();
		byte[] buf = new byte[1024];
		while (!deflater.finished()) deflated.write(buf, 0, deflater.deflate(buf));
		deflater.end();
		List<byte[]> parts = new ArrayList<byte[]>();
		parts.add(ascii("Comment"));
		parts.add(new byte[] {0});
		parts.add(new byte[] {0}); // compression method: deflate
		parts.add(deflated.toByteArray());
		byte[] png = concat(Arrays.asList(SIGNATURE, chunk("IHDR", ihdr(1, 1)), chunk("zTXt", concat(parts)), chunk("IEND", new byte[0])));
		Map<String, String> r = scan(png, 5);
		assertEquals("compressed comment, hello", r.get("pngComment"));
	}
	
	public void testItxtUncompressed() {
		// keyword\0 flag method language\0 translated\0 text(utf-8)
		List<byte[]> parts = new ArrayList<byte[]>();
		parts.add(ascii("Description"));
		parts.add(new byte[] {0, 0, 0});
		parts.add(ascii("en"));
		parts.add(new byte[] {0});
		parts.add(new byte[] {0});
		parts.add("caf\u00e9 unicode \u2603".getBytes(StandardCharsets.UTF_8));
		byte[] png = concat(Arrays.asList(SIGNATURE, chunk("IHDR", ihdr(10, 20)), chunk("iTXt", concat(parts)), chunk("IEND", new byte[0])));
		Map<String, String> r = scan(png, 3);
		assertEquals("caf\u00e9 unicode \u2603", r.get("pngText.Description"));
	}
	
	public void testHugeIdatIsSkippedNotStored() {
		byte[] junk = new byte[300 * 1024];
		Arrays.fill(junk, (byte) 0x5A);
		byte[] png = concat(Arrays.asList(
			SIGNATURE, chunk("IHDR", ihdr(32, 32)), chunk("IDAT", junk),
			chunk("tEXt", concat(Arrays.asList(ascii("Comment"), new byte[] {0}, ascii("after idat")))),
			chunk("IEND", new byte[0])
		));
		Map<String, String> r = scan(png, 8192);
		assertEquals("32px,32px", r.get("imageDimensions"));
		assertEquals("after idat", r.get("pngComment"));
	}
	
	public void testOversizedTextChunkSkipped() {
		// A tEXt claiming more than the cap is skipped; parsing continues after it.
		byte[] over = new byte[PngSink.TEXT_CHUNK_CAP + 8];
		List<byte[]> pngParts = new ArrayList<byte[]>();
		pngParts.add(SIGNATURE);
		pngParts.add(chunk("IHDR", ihdr(4, 4)));
		pngParts.add(chunk("tEXt", over));
		pngParts.add(chunk("tEXt", concat(Arrays.asList(ascii("Keyword"), new byte[] {0}, ascii("survivor")))));
		pngParts.add(chunk("IEND", new byte[0]));
		Map<String, String> r = scan(concat(pngParts), 1000);
		assertEquals(null, r.get("pngText.Comment"));
		assertEquals("survivor", r.get("pngText.Keyword"));
	}
	
	public void testByteAtATimeFeedingMatchesWholeFeed() {
		byte[] png = concat(Arrays.asList(
			SIGNATURE, chunk("IHDR", ihdr(100, 50)),
			chunk("tEXt", concat(Arrays.asList(ascii("Title"), new byte[] {0}, ascii("boundary test")))),
			chunk("IEND", new byte[0])
		));
		Map<String, String> whole = scan(png, png.length);
		Map<String, String> dribbled = scan(png, 1);
		assertEquals(whole, dribbled);
	}
	
	public void testTruncatedMidChunkKeepsEarlierResults() {
		byte[] png = concat(Arrays.asList(
			SIGNATURE, chunk("IHDR", ihdr(7, 8)),
			chunk("tEXt", concat(Arrays.asList(ascii("Comment"), new byte[] {0}, ascii("never completes"))))
		));
		byte[] cut = Arrays.copyOf(png, png.length - 5); // lop off tail of the tEXt
		Map<String, String> r = scan(cut, 6);
		assertEquals("7px,8px", r.get("imageDimensions"));
		assertEquals(null, r.get("pngComment"));
	}
}
