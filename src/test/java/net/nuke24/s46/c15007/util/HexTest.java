package net.nuke24.s46.c15007.util;

import junit.framework.TestCase;

/** Hex round-tripping and the RFC-ish basics. */
public class HexTest extends TestCase {
	public void testEncodeKnownVectors() {
		assertEquals("", Hex.encode(new byte[0]));
		assertEquals("00", Hex.encode(new byte[] {0}));
		assertEquals("ff", Hex.encode(new byte[] {(byte) 0xFF}));
		assertEquals("48656c6c6f", Hex.encode("Hello".getBytes(java.nio.charset.StandardCharsets.US_ASCII)));
	}
	
	public void testDecodeRoundTrips() {
		byte[] data = new byte[256];
		for (int i = 0; i < 256; i++) data[i] = (byte) i;
		String hex = Hex.encode(data);
		assertEquals(512, hex.length());
		assertTrue(ArraysEquals(data, Hex.decode(hex)));
	}
	
	public void testDecodeRejectsBadInput() {
		try {
			Hex.decode("abc"); // odd length
			fail("odd-length hex should throw");
		} catch (IllegalArgumentException expected) {}
		try {
			Hex.decode("zz");
			fail("non-hex chars should throw");
		} catch (IllegalArgumentException expected) {}
	}
	
	private static boolean ArraysEquals(byte[] a, byte[] b) {
		if (a.length != b.length) return false;
		for (int i = 0; i < a.length; i++) {
			if (a[i] != b[i]) return false;
		}
		return true;
	}
}
