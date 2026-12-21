package net.nuke24.s46.c15007.output;

import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.Map;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResultKey;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;

/** The presentation table: predicate URIs, |encoding annotations, fan-outs. */
public class JSONRendererTest extends TestCase {
	private static final String NS = Predicates.NS;
	
	public void testDigestUrnAndHexRenderings() throws Exception {
		GrokResults bag = new GrokResults();
		byte[] bitprint44 = new byte[44];
		Arrays.fill(bitprint44, (byte) 0xAB);
		bag.push(Predicates.BITPRINT_DIGEST.result(bitprint44));
		byte[] sha1 = java.security.MessageDigest.getInstance("SHA-1")
			.digest("Hello, world!".getBytes(StandardCharsets.UTF_8));
		bag.push(Predicates.SHA1_DIGEST.result(sha1));
		Map<String, String> out = JSONRenderer.render(bag);
		// key shapes:
		assertTrue(out.keySet().contains(NS + "bitprintDigest|urn"));
		assertTrue(out.keySet().contains(NS + "sha1Digest|urn"));
		// the doc's known-answer urn for that sha1 (HashURNs.html):
		assertEquals("urn:sha1:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ",
			out.get(NS + "sha1Digest|urn"));
	}
	
	public void testCrc32FansOutToHexAndSignedDecimal() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.CRC32.result(0xcbf43926L));
		Map<String, String> out = JSONRenderer.render(bag);
		assertEquals("cbf43926", out.get(NS + "crc32|hex"));
		assertEquals("-873187034", out.get(NS + "crc32|signedDecimal"));
	}
	
	public void testGitObjectRendersAsUriScheme() {
		GrokResults bag = new GrokResults();
		// sha1 hex of the empty blob (from the x-git-object doc)
		byte[] raw = new byte[20];
		bag.push(Predicates.GIT_OBJECT_DIGEST.result(raw));
		assertEquals("x-git-object:" + repeat("00", 20),
			JSONRenderer.render(bag).get(NS + "gitObjectDigest|x-git-object"));
	}
	
	public void testLiteralsNeedNoEncoding() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.SHEBANG.result("#!/bin/sh"));
		bag.push(Predicates.IMAGE_DIMENSIONS.result("640px,480px"));
		Map<String, String> out = JSONRenderer.render(bag);
		assertEquals("#!/bin/sh", out.get(NS + "shebang"));
		assertEquals("640px,480px", out.get(NS + "imageDimensions"));
	}
	
	public void testDynamicFamiliesAndAliases() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.pngText("Author").result("Spiker"));
		bag.push(Predicates.pngText("Comment").result("hi"));
		bag.push(Predicates.id3v2Frame("TIT2").result("Phangheiser"));
		bag.push(Predicates.id3v2Frame("TSSE").result("Lavf"));
		Map<String, String> out = JSONRenderer.render(bag);
		assertEquals("Spiker", out.get(NS + "pngText:Author"));
		assertEquals("hi", out.get(NS + "pngText:Comment"));
		assertEquals("hi", out.get(NS + "pngComment")); // alias fan-out
		assertEquals("Phangheiser", out.get(NS + "id3v2:TIT2"));
		assertEquals("Phangheiser", out.get(NS + "id3:title")); // alias fan-out
		assertEquals("Lavf", out.get(NS + "id3v2:TSSE"));
		assertEquals(null, out.get(NS + "id3:")); // no alias for TSSE
	}
	
	public void testCanonicalOrderBeforeDynamic() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.pngText("Author").result("x"));
		bag.push(Predicates.CRC32.result(0L));
		String[] keys = JSONRenderer.render(bag).keySet().toArray(new String[0]);
		assertEquals(NS + "crc32|hex", keys[0]); // table order wins over insertion
		assertEquals(NS + "crc32|signedDecimal", keys[1]);
		assertTrue(keys[2].endsWith("pngText:Author"));
	}
	
	public void testUnknownNonStringPredicateThrows() {
		GrokResults bag = new GrokResults();
		bag.push(new GrokResultKey<byte[]>("tag:elsewhere.mystery", byte[].class)
			.result(new byte[] {1}));
		try {
			JSONRenderer.render(bag);
			fail("unknown typed predicate should throw");
		} catch (IllegalArgumentException expected) {
			assertTrue(expected.getMessage(), expected.getMessage().contains("mystery"));
		}
	}
	
	public void testUnknownStringPredicateRendersUnderOwnUri() {
		GrokResults bag = new GrokResults();
		bag.push(new GrokResultKey<String>("tag:elsewhere.note", String.class)
			.result("third-party literal"));
		assertEquals("third-party literal", JSONRenderer.render(bag).get("tag:elsewhere.note"));
	}
	
	public void testTypeMismatchThrows() {
		// Build a key/value pair that agrees (so GrokResult accepts it)
		// but fool the bag with a different-typed value via a second key
		// sharing the URI -- the renderer's rule encoders must still throw
		// on an unexpected runtime type.
		GrokResults bag = new GrokResults();
		bag.push(new GrokResultKey<Long>(Predicates.CRC32.uri(), Long.class).result(42L));
		Map<String, String> out = JSONRenderer.render(bag);
		assertEquals("0000002a", out.get(NS + "crc32|hex")); // same URI: rule matches by uri equality
		// and now a Map-valued impostor under the digest uri:
		GrokResults evil = new GrokResults();
		evil.push(new GrokResultKey<Object>(Predicates.SHA1_DIGEST.uri(), Object.class)
			.result(new java.util.HashMap<String, String>()));
		try {
			JSONRenderer.render(evil);
			fail("Map where byte[] expected should throw");
		} catch (IllegalArgumentException expected) {}
	}
	
	private static String repeat(String s, int n) {
		StringBuilder sb = new StringBuilder();
		for (int i = 0; i < n; i++) sb.append(s);
		return sb.toString();
	}
}
