package net.nuke24.s46.c15007;

import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Arrays;
import java.util.Map;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.Grokker;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.grok.Scan;
import net.nuke24.s46.c15007.output.JSONRenderer;

/** Registry contents and end-to-end key coverage. */
public class ExtractorsTest extends TestCase {
	public void testRegistryNames() {
		assertEquals(
			"bitprint, sha1, md5, gitobject, crc32, inetChecksum, first16, last16, formatLine, png, imageDimensions, id3v2",
			Extractors.names());
	}
	
	public void testSelectRejectsUnknown() {
		try {
			Extractors.select(Arrays.asList("bitprint", "nonexistent"));
			fail("unknown name should throw");
		} catch (IllegalArgumentException expected) {
			assertTrue(expected.getMessage(), expected.getMessage().contains("nonexistent"));
		}
	}
	
	public void testSelectDedupesRepeats() throws Exception {
		// A doubled selection must not trip the duplicate-predicate throw
		// at scan time (it would fail the whole file otherwise):
		Path temp = Files.createTempFile("c15007-dedupe", ".bin");
		try {
			Files.write(temp, new byte[] {1, 2, 3});
			Map<String, String> out = JSONRenderer.render(Scan.grokFile(temp,
				Extractors.select(Arrays.asList("crc32", "crc32"))).results);
			assertTrue(out.containsKey(Predicates.NS + "crc32|hex"));
		} finally {
			Files.deleteIfExists(temp);
		}
	}
	
	public void testSelectAllRunsEveryGrokker() throws Exception {
		byte[] data = "#!/bin/sh\necho hi\n".getBytes(StandardCharsets.UTF_8);
		Path temp = Files.createTempFile("c15007-extractors", ".sh");
		try {
			Files.write(temp, data);
			Map<String, String> out = JSONRenderer.render(
				Scan.grokFile(temp, Extractors.select(Arrays.asList("all"))).results);
			for (String key : Arrays.asList(
				Predicates.NS + "bitprintDigest|urn", Predicates.NS + "sha1Digest|urn",
				Predicates.NS + "md5Digest|hex", Predicates.NS + "gitObjectDigest|x-git-object",
				Predicates.NS + "crc32|hex", Predicates.NS + "crc32|signedDecimal",
				Predicates.NS + "inetChecksum|hex", Predicates.NS + "first16Bytes|hex",
				Predicates.NS + "last16Bytes|hex", Predicates.NS + "shebang"
			)) {
				assertNotNull("missing key " + key + " in " + out, out.get(key));
			}
			// png/imageDimensions/id3v2 correctly stay silent on a shell script:
			assertEquals(null, out.get(Predicates.NS + "imageFormat"));
		} finally {
			Files.deleteIfExists(temp);
		}
	}
	
	public void testSelectSubset() throws Exception {
		byte[] data = "abc".getBytes(StandardCharsets.UTF_8);
		Path temp = Files.createTempFile("c15007-subset", ".bin");
		try {
			Files.write(temp, data);
			Grokker only = Extractors.select(Arrays.asList("crc32"));
			Map<String, String> out = JSONRenderer.render(Scan.grokFile(temp, only).results);
			assertEquals("352441c2", out.get(Predicates.NS + "crc32|hex")); // crc32("abc")
			assertEquals(2, out.size()); // hex + signedDecimal, from ONE predicate
			assertFalse(out.containsKey(Predicates.NS + "bitprintDigest|urn"));
		} finally {
			Files.deleteIfExists(temp);
		}
	}
}
