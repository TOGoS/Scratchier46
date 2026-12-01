package net.nuke24.s46.c15007.hash;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;

import junit.framework.TestCase;

/**
 * Known answers for the hash package ported from Scratch38-S0036
 * (which in turn carries the public-domain Bitzi Tiger/TigerTree/Base32).
 * Vectors: nuke24.net/docs/2015/HashURNs.html and RFC 4648.
 */
public class HashKnownAnswersTest extends TestCase {
	private static final byte[] HELLO_WORLD = "Hello, world!".getBytes(StandardCharsets.UTF_8);
	private static final String HELLO_WORLD_BITPRINT =
		"urn:bitprint:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ.276TET7NAXG7FVCDQWOENOX4VABJSZ4GBV7QATQ";
	
	private static byte[] bitprintOf(byte[] data) {
		MessageDigest md = new BitprintDigest();
		return md.digest(data);
	}
	
	public void testBitprintOfHelloWorld() {
		assertEquals(44, bitprintOf(HELLO_WORLD).length);
		assertEquals(HELLO_WORLD_BITPRINT, BitprintScheme.instance.hashToUri(bitprintOf(HELLO_WORLD)));
	}
	
	public void testBitprintDigestUriViaSchemeNewDigest() {
		MessageDigest md = BitprintScheme.instance.newDigest();
		md.update(HELLO_WORLD);
		assertEquals(HELLO_WORLD_BITPRINT, BitprintScheme.instance.hashToUri(md.digest()));
	}
	
	public void testSha1PartMatchesPlatformSha1() throws Exception {
		byte[] hash = bitprintOf(HELLO_WORLD);
		byte[] sha1 = MessageDigest.getInstance("SHA-1").digest(HELLO_WORLD);
		for (int i = 0; i < 20; i++) {
			assertEquals("sha1 byte " + i, sha1[i], hash[i]);
		}
	}
	
	public void testTigerTreePartMatchesLeafTigerOfSmallInput() {
		// Under 1024 bytes, THEX is just Tiger over (0x00 ++ data); pin that
		// the tree degenerated correctly (guards a copy/munging error).
		byte[] hash = bitprintOf(HELLO_WORLD);
		MessageDigest tiger = new Tiger();
		tiger.update((byte) 0);
		tiger.update(HELLO_WORLD);
		byte[] leaf = tiger.digest();
		assertEquals(24, leaf.length);
		for (int i = 0; i < 24; i++) {
			assertEquals("tiger byte " + i, leaf[i], hash[20 + i]);
		}
	}
	
	public void testUrnShape() {
		String urn = BitprintScheme.instance.hashToUri(bitprintOf(new byte[0]));
		assertTrue(urn, urn.matches("urn:bitprint:[A-Z2-7]{32}\\.[A-Z2-7]{39}"));
	}
	
	public void testSha1Scheme() throws Exception {
		byte[] sha1 = MessageDigest.getInstance("SHA-1").digest(HELLO_WORLD);
		assertEquals("urn:sha1:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ", SHA1Scheme.instance.hashToUri(sha1));
	}
	
	public void testBase32Rfc4648VectorsUnpadded() {
		// RFC 4648 examples, minus padding (the Bitzi encoder omits '=').
		assertEquals("", Base32.encode(new byte[0]));
		assertEquals("MY", b32("f"));
		assertEquals("MZXQ", b32("fo"));
		assertEquals("MZXW6", b32("foo"));
		assertEquals("MZXW6YQ", b32("foob"));
		assertEquals("MZXW6YTB", b32("fooba"));
		assertEquals("MZXW6YTBOI", b32("foobar"));
	}
	
	private static String b32(String s) {
		return Base32.encode(s.getBytes(StandardCharsets.US_ASCII));
	}
	
	public void testBase32DecodeRoundTrips() {
		byte[] data = new byte[200];
		new java.util.Random(7L).nextBytes(data);
		byte[] back = Base32.decode(Base32.encode(data));
		assertEquals(data.length, back.length);
		for (int i = 0; i < data.length; i++) {
			assertEquals("byte " + i, data[i], back[i]);
		}
	}
}
