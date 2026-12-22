package net.nuke24.s46.c15011;

import java.io.ByteArrayOutputStream;
import java.io.PrintStream;
import java.net.InetSocketAddress;
import java.net.SocketAddress;
import java.nio.charset.StandardCharsets;

import junit.framework.TestCase;

/** Framing, headers, and text/binary detection of the print backend; no sockets involved. */
public class TextPrintBackendTest extends TestCase {
	private static final InetSocketAddress SENDER = new InetSocketAddress("192.0.2.1", 47000);
	private static final InetSocketAddress SENDER6 = new InetSocketAddress("2001:db8::1", 47000);
	
	private ByteArrayOutputStream bytes;
	private PrintStream out;
	private TextPrintBackend backend;
	
	@Override
	protected void setUp() throws Exception {
		bytes = new ByteArrayOutputStream();
		out = new PrintStream(bytes, true, "UTF-8");
		backend = new TextPrintBackend(out);
	}
	
	private String print(SocketAddress sender, byte[] payload) throws Exception {
		backend.accept(new Packet(sender, payload));
		out.flush();
		return new String(bytes.toByteArray(), StandardCharsets.UTF_8);
	}
	
	private String print(byte[] payload) throws Exception {
		return print(SENDER, payload);
	}
	
	private static byte[] utf8(String text) {
		return text.getBytes(StandardCharsets.UTF_8);
	}
	
	/** The frame line, the header lines, and the blank line before the content. */
	private static String headerBlock(String source, int contentLength) {
		return TextPrintBackend.FRAME + "\n"
			+ "source " + source + "\n"
			+ "content-length " + contentLength + "\n"
			+ "\n";
	}
	
	public void testFrameIsSixtyThreeHashes() {
		assertEquals(TextPrintBackend.FRAME_CHARACTER_COUNT, TextPrintBackend.FRAME.length());
		for (int i = 0; i < TextPrintBackend.FRAME.length(); i++) {
			assertEquals(TextPrintBackend.FRAME_CHARACTER, TextPrintBackend.FRAME.charAt(i));
		}
	}
	
	public void testTextPayloadIsFramedWithHeaders() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 5) + "hello\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("hello"))
		);
	}
	
	public void testTrailingNewlineIsNotDoubled() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 3) + "hi\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("hi\n"))
		);
	}
	
	public void testMultibyteUtf8TextCountsBytesNotChars() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 10) + "café ☕\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("café ☕\n"))
		);
	}
	
	public void testWhitespaceControlsAreStillText() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 7) + "a\tb\r\nc\n" + TextPrintBackend.FRAME + "\n",
			print(utf8("a\tb\r\nc\n"))
		);
	}
	
	public void testEmptyPayloadIsAnEmptyContentLine() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 0) + "\n" + TextPrintBackend.FRAME + "\n",
			print(new byte[0])
		);
	}
	
	public void testIpv6SenderIsBracketed() throws Exception {
		assertEquals(
			headerBlock("[2001:db8::1]:47000", 1) + "x\n" + TextPrintBackend.FRAME + "\n",
			print(SENDER6, utf8("x"))
		);
	}
	
	public void testIpv6Compression() {
		assertEquals("2001:db8::1", TextPrintBackend.compressIpv6("2001:db8:0:0:0:0:0:1"));
		assertEquals("::1", TextPrintBackend.compressIpv6("0:0:0:0:0:0:0:1"));
		assertEquals("::", TextPrintBackend.compressIpv6("0:0:0:0:0:0:0:0"));
		// A single zero group must not become "::" (RFC 5952 section 4.2.2)...
		assertEquals("1:0:2:3:4:5:6:7", TextPrintBackend.compressIpv6("1:0:2:3:4:5:6:7"));
		// ...but the leftmost of two equal runs wins (section 4.2.3)...
		assertEquals("1::2:0:0:3:4", TextPrintBackend.compressIpv6("1:0:0:2:0:0:3:4"));
		// ...and a scope id rides along.
		assertEquals("fe80::1%eth0", TextPrintBackend.compressIpv6("fe80:0:0:0:0:0:0:1%eth0"));
		// Non-eight-group input is left alone rather than mangled.
		assertEquals("2001:db8::1", TextPrintBackend.compressIpv6("2001:db8::1"));
	}
	
	public void testNulByteIsNotText() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 2) + "<2 non-text bytes: 0041>\n" + TextPrintBackend.FRAME + "\n",
			print(new byte[] { 0x00, 0x41 })
		);
	}
	
	public void testMalformedUtf8IsNotText() throws Exception {
		assertEquals(
			headerBlock("192.0.2.1:47000", 2) + "<2 non-text bytes: c328>\n" + TextPrintBackend.FRAME + "\n",
			print(new byte[] { (byte)0xc3, 0x28 })
		);
	}
	
	public void testLongBinaryPreviewIsTruncated() throws Exception {
		byte[] payload = new byte[70];
		for (int i = 0; i < payload.length; i++) {
			payload[i] = (byte)i;
		}
		String output = print(payload);
		assertTrue(output.contains(headerBlock("192.0.2.1:47000", 70)));
		assertTrue(output.contains("<70 non-text bytes: 000102030405"));
		assertTrue(output.contains("...>\n" + TextPrintBackend.FRAME));
	}
}
