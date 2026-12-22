package net.nuke24.s46.c15011;

import java.io.ByteArrayOutputStream;
import java.io.PrintStream;
import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;

import junit.framework.TestCase;

/** Framing and text/binary detection of the print backend; no sockets involved. */
public class TextPrintBackendTest extends TestCase {
	private static final InetSocketAddress SENDER = new InetSocketAddress("192.0.2.1", 47000);
	
	private ByteArrayOutputStream bytes;
	private PrintStream out;
	private TextPrintBackend backend;
	
	@Override
	protected void setUp() throws Exception {
		bytes = new ByteArrayOutputStream();
		out = new PrintStream(bytes, true, "UTF-8");
		backend = new TextPrintBackend(out);
	}
	
	private String print(byte[] payload) throws Exception {
		backend.accept(new Packet(SENDER, payload));
		out.flush();
		return new String(bytes.toByteArray(), StandardCharsets.UTF_8);
	}
	
	private static byte[] utf8(String text) {
		return text.getBytes(StandardCharsets.UTF_8);
	}
	
	public void testFrameIsSixtyThreeHashes() {
		assertEquals(TextPrintBackend.FRAME_CHARACTER_COUNT, TextPrintBackend.FRAME.length());
		for (int i = 0; i < TextPrintBackend.FRAME.length(); i++) {
			assertEquals(TextPrintBackend.FRAME_CHARACTER, TextPrintBackend.FRAME.charAt(i));
		}
	}
	
	public void testTextPayloadIsFramed() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\nhello\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("hello"))
		);
	}
	
	public void testTrailingNewlineIsNotDoubled() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\nhi\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("hi\n"))
		);
	}
	
	public void testMultibyteUtf8Text() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\ncafé ☕\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("café ☕\n"))
		);
	}
	
	public void testWhitespaceControlsAreStillText() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\na\tb\r\nc\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("a\tb\r\nc\n"))
		);
	}
	
	public void testNulByteIsNotText() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\n<2 non-text bytes: 0041>\n" + TextPrintBackend.FRAME + "\n",
			print(new byte[] { 0x00, 0x41 })
		);
	}
	
	public void testMalformedUtf8IsNotText() throws Exception {
		assertEquals(
			TextPrintBackend.FRAME + "\n<2 non-text bytes: c328>\n" + TextPrintBackend.FRAME + "\n",
			print(new byte[] { (byte)0xc3, 0x28 })
		);
	}
	
	public void testLongBinaryPreviewIsTruncated() throws Exception {
		byte[] payload = new byte[70];
		for (int i = 0; i < payload.length; i++) {
			payload[i] = (byte)i;
		}
		String output = print(payload);
		assertTrue(output.contains("<70 non-text bytes: 000102030405"));
		assertTrue(output.contains("...>\n" + TextPrintBackend.FRAME));
	}
}
