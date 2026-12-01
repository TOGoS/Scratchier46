package net.nuke24.s46.c15007.sink;

import java.io.ByteArrayOutputStream;
import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.Optional;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;

/** ID3v2.2/2.3/2.4 text frames, unsync de-stuffing, flags, and robustness. */
public class Id3v2SinkTest extends TestCase {
	
	// ---- construction helpers ----
	
	private static byte[] frame(int version, String id, int flags, byte[] content) {
		ByteArrayOutputStream f = new ByteArrayOutputStream();
		byte[] idBytes = id.getBytes(StandardCharsets.US_ASCII);
		int size = content.length;
		if (version == 2) {
			f.write(idBytes, 0, 3);
			f.write((size >>> 16) & 0xFF); f.write((size >>> 8) & 0xFF); f.write(size & 0xFF);
		} else {
			f.write(idBytes, 0, 4);
			if (version == 4) { // synchsafe
				f.write((size >>> 21) & 0x7F); f.write((size >>> 14) & 0x7F);
				f.write((size >>> 7) & 0x7F); f.write(size & 0x7F);
			} else {
				f.write((size >>> 24) & 0xFF); f.write((size >>> 16) & 0xFF);
				f.write((size >>> 8) & 0xFF); f.write(size & 0xFF);
			}
			f.write((flags >>> 8) & 0xFF); f.write(flags & 0xFF);
		}
		f.write(content, 0, content.length);
		return f.toByteArray();
	}
	
	private static byte[] tag(int version, int flags, byte[]... frameBytes) {
		int size = 0;
		for (byte[] f : frameBytes) size += f.length;
		ByteArrayOutputStream t = new ByteArrayOutputStream();
		t.write('I'); t.write('D'); t.write('3');
		t.write(version); t.write(0); t.write(flags);
		t.write((size >>> 21) & 0x7F); t.write((size >>> 14) & 0x7F);
		t.write((size >>> 7) & 0x7F); t.write(size & 0x7F);
		for (byte[] f : frameBytes) t.write(f, 0, f.length);
		return t.toByteArray();
	}
	
	/** Text frame content: encoding byte + ISO-8859-1/UTF-8 text + NUL. */
	private static byte[] textContent(int enc, String s, boolean nulTerminate) {
		byte[] raw = enc == 1 || enc == 2 ? encodeUtf16le(s) : s.getBytes(StandardCharsets.UTF_8);
		if (enc == 0) raw = s.getBytes(StandardCharsets.ISO_8859_1);
		ByteArrayOutputStream out = new ByteArrayOutputStream();
		out.write(enc);
		out.write(raw, 0, raw.length);
		if (nulTerminate) {
			out.write(0);
			if (enc == 1 || enc == 2) out.write(0);
		}
		return out.toByteArray();
	}
	
	private static byte[] encodeUtf16le(String s) {
		byte[] full = s.getBytes(StandardCharsets.UTF_16LE);
		return full;
	}
	
	private static GrokResults scan(byte[] data, int chunkSize) {
		GrokResults results = new GrokResults();
		ByteSink sink = new Id3v2Sink(results);
		ByteSequence window = new ByteSequence();
		for (int off = 0; off < data.length; off += chunkSize) {
			int len = Math.min(chunkSize, data.length - off);
			window.set(Arrays.copyOfRange(data, off, off + len), 0, len);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
		return results;
	}
	
	// ---- tests ----
	
	public void testNotId3() {
		assertTrue(scan("abcdefgh".getBytes(StandardCharsets.US_ASCII), 4).asMap().isEmpty());
	}
	
	public void testV23Latin1FramesAndAliases() {
		byte[] t = tag(3, 0,
			frame(3, "TIT2", 0, textContent(0, "Test Title", true)),
			frame(3, "TPE1", 0, textContent(0, "Tester", true)),
			frame(3, "TRCK", 0, textContent(0, "4/12", true))
		);
		GrokResults r = scan(t, 4096);
		assertEquals("Test Title", r.value(Predicates.id3v2Frame("TIT2")));
		assertEquals("Tester", r.value(Predicates.id3v2Frame("TPE1")));
		assertEquals("4/12", r.value(Predicates.id3v2Frame("TRCK")));
		// friendly id3:* spellings are the renderer's business, not pushes:
		assertEquals(null, r.value(Predicates.id3Friendly("title")));
	}
	
	public void testV24Utf8Synchsafe() {
		byte[] t = tag(4, 0,
			frame(4, "TIT2", 0, textContent(3, "caf\u00e9 \u2603 utf8", true)),
			frame(4, "TDRC", 0, textContent(3, "2022-10-08", true))
		);
		GrokResults r = scan(t, 9);
		assertEquals("caf\u00e9 \u2603 utf8", r.value(Predicates.id3v2Frame("TIT2")));
		assertEquals("2022-10-08", r.value(Predicates.id3v2Frame("TDRC")));
	}
	
	public void testV22ThreeCharIds() {
		byte[] t = tag(2, 0,
			frame(2, "TT2", 0, textContent(0, "old school", true)),
			frame(2, "TP1", 0, textContent(0, "OG", true))
		);
		GrokResults r = scan(t, 5);
		assertEquals("old school", r.value(Predicates.id3v2Frame("TT2")));
		assertEquals("OG", r.value(Predicates.id3v2Frame("TP1")));
	}
	
	public void testUtf16BomEncoding() {
		// enc 1 with LE BOM
		byte[] bommed;
		{
			byte[] le = "wide".getBytes(StandardCharsets.UTF_16LE); // no BOM from explicit LE
			byte[] withBom = new byte[2 + le.length];
			withBom[0] = (byte) 0xFF; withBom[1] = (byte) 0xFE;
			System.arraycopy(le, 0, withBom, 2, le.length);
			ByteArrayOutputStream out = new ByteArrayOutputStream();
			out.write(1);
			out.write(withBom, 0, withBom.length);
			out.write(0); out.write(0);
			bommed = out.toByteArray();
		}
		byte[] t = tag(3, 0, frame(3, "TIT2", 0, bommed));
		assertEquals("wide", scan(t, 7).value(Predicates.id3v2Frame("TIT2")));
	}
	
	public void testPaddingStopsParsing() {
		ByteArrayOutputStream frames = new ByteArrayOutputStream();
		byte[] f = frame(3, "TALB", 0, textContent(0, "Padded Album", true));
		frames.write(f, 0, f.length);
		byte[] pad = new byte[16]; // zeros
		frames.write(pad, 0, pad.length);
		byte[] t = tag(3, 0, frames.toByteArray());
		GrokResults r = scan(t, 6);
		assertEquals("Padded Album", r.value(Predicates.id3v2Frame("TALB")));
	}
	
	public void testWholeTagUnsyncDestuffsContentAndHeaders() {
		// v2.3 tag with unsync flag; a text frame containing 0xFF 0x00 must
		// survive de-stuffing (and the stuffed zeros count in sizes).
		byte[] content = textContent(0, "a", true); // enc byte + 'a' + NUL
		// Manually craft a frame whose raw text holds 0xFF, then stuff it.
		ByteArrayOutputStream raw = new ByteArrayOutputStream();
		raw.write(0); // latin-1
		raw.write('x'); raw.write(0xFF); raw.write('y'); raw.write(0x00); // text "x\uFFFBy" NUL
		byte[] unstuffed = raw.toByteArray();
		ByteArrayOutputStream stuffed = new ByteArrayOutputStream();
		for (byte bb : unstuffed) {
			stuffed.write(bb & 0xFF);
			if ((bb & 0xFF) == 0xFF) stuffed.write(0x00);
		}
		byte[] st = stuffed.toByteArray();
		// v2.3 frame header with BINARY size of the stuffed content:
		ByteArrayOutputStream fr = new ByteArrayOutputStream();
		byte[] id = "TIT2".getBytes(StandardCharsets.US_ASCII);
		fr.write(id, 0, 4);
		int n = st.length;
		fr.write((n >>> 24) & 0xFF); fr.write((n >>> 16) & 0xFF); fr.write((n >>> 8) & 0xFF); fr.write(n & 0xFF);
		fr.write(0); fr.write(0);
		fr.write(st, 0, st.length);
		byte[] full = tag(3, 0x80, fr.toByteArray());
		GrokResults r = scan(full, 3);
		assertEquals("x\u00FFy", r.value(Predicates.id3v2Frame("TIT2"))); // latin-1: 0xFF is ÿ
	}
	
	public void testV24FrameLevelUnsyncAndDli() {
		// content: [enc][text][NUL], DLI prefix (synchsafe unstuffed size), FF stuffed
		ByteArrayOutputStream content = new ByteArrayOutputStream();
		// DLI: unstuffed size of the (enc+text+NUL) part = 4 for enc 'T\0'? construct below
		byte[] plain = textContent(3, "a", true); // 0x03 'a' 0x00
		byte[] stuffed = new byte[] {0x03, 'a', (byte) 0xFF, 0x00 /* stuffed zero */, 'b', 0x00};
		// DLI = synchsafe of unstuffed length (5: 03 61 FF 62 00)
		int unstuffed = 5;
		content.write(new byte[] {(byte) ((unstuffed >>> 21) & 0x7F), (byte) ((unstuffed >>> 14) & 0x7F),
			(byte) ((unstuffed >>> 7) & 0x7F), (byte) (unstuffed & 0x7F)}, 0, 4);
		content.write(stuffed, 0, stuffed.length);
		byte[] body = content.toByteArray();
		byte[] t = tag(4, 0, frame(4, "TIT2", 0x0004 | 0x0002, body)); // unsync + DLI
		GrokResults r = scan(t, 4);
		assertEquals("a\uFFFDb", r.value(Predicates.id3v2Frame("TIT2")));
	}
	
	public void testBinaryFrameSkippedTextStillFound() {
		byte[] apic = new byte[2000];
		Arrays.fill(apic, (byte) 0xAA);
		byte[] t = tag(3, 0,
			frame(3, "APIC", 0, apic),
			frame(3, "TIT2", 0, textContent(0, "after art", true))
		);
		GrokResults r = scan(t, 512);
		assertEquals("after art", r.value(Predicates.id3v2Frame("TIT2")));
		assertEquals(null, r.value(Predicates.id3v2Frame("APIC")));
	}
	
	public void testEncryptedFlagSkipsFrameButParsingContinues() {
		byte[] t = tag(4, 0,
			frame(4, "TIT2", 0x4000, textContent(3, "secret", true)), // encrypted flag
			frame(4, "TPE1", 0, textContent(3, "visible", true))
		);
		GrokResults r = scan(t, 11);
		assertEquals(null, r.value(Predicates.id3v2Frame("TIT2")));
		assertEquals("visible", r.value(Predicates.id3v2Frame("TPE1")));
	}
	
	public void testUnsupportedVersionDies() {
		byte[] t = new byte[] {'I', 'D', '3', 1, 0, 0, 0, 0, 0, 10}; // v2.1-era version byte: unsupported
		assertTrue(scan(t, 4).asMap().isEmpty());
	}
	
	public void testTruncatedTagYieldsCompletedFrames() {
		byte[] t = tag(3, 0,
			frame(3, "TIT2", 0, textContent(0, "complete", true)),
			frame(3, "TALB", 0, textContent(0, "cut off", true))
		);
		byte[] cut = Arrays.copyOf(t, t.length - 3);
		GrokResults r = scan(cut, 5);
		assertEquals("complete", r.value(Predicates.id3v2Frame("TIT2")));
		assertEquals(null, r.value(Predicates.id3v2Frame("TALB")));
	}
	
	public void testByteAtATimeParity() {
		byte[] t = tag(4, 0,
			frame(4, "TIT2", 0, textContent(3, "parity", true)),
			frame(4, "TCON", 0, textContent(3, "Synthwave", true))
		);
		assertEquals(scan(t, 4096).asMap(), scan(t, 1).asMap());
	}
}
