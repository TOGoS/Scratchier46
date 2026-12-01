package net.nuke24.s46.c15007;

import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.FileContext;

/** Registry contents and end-to-end key coverage. */
public class ExtractorsTest extends TestCase {
	public void testRegistryNames() {
		StringBuilder names = new StringBuilder();
		for (Extractors.Entry e : Extractors.ALL) {
			if (names.length() > 0) names.append(',');
			names.append(e.name);
		}
		assertEquals("bitprint,sha1,md5,gitobject,crc32,sfv,inetChecksum,first16,last16,formatLine,png,imageDimensions,id3v2", names.toString());
	}
	
	public void testSelect() {
		assertSame(Extractors.ALL, Extractors.select(Arrays.asList("all")));
		List<Extractors.Entry> two = Extractors.select(Arrays.asList("crc32", "bitprint"));
		// Registry order, not request order:
		assertEquals(Arrays.asList("bitprint", "crc32"), namesOf(two));
		try {
			Extractors.select(Arrays.asList("bitprint", "nonexistent"));
			fail("unknown name should throw");
		} catch (IllegalArgumentException expected) {
			assertTrue(expected.getMessage(), expected.getMessage().contains("nonexistent"));
		}
	}
	
	private static List<String> namesOf(List<Extractors.Entry> entries) {
		List<String> out = new java.util.ArrayList<String>();
		for (Extractors.Entry e : entries) out.add(e.name);
		return out;
	}
	
	public void testEveryExtractorProducesItsKey() throws Exception {
		byte[] data = "#!/bin/sh\necho hi\n".getBytes(StandardCharsets.UTF_8);
		Path temp = Files.createTempFile("c15007-extractors", ".sh");
		try {
			Files.write(temp, data);
			Map<String, String> results = new LinkedHashMap<String, String>();
			FileContext file = new FileContext(temp, data.length);
			List<ByteSink> sinks = new java.util.ArrayList<ByteSink>();
			for (Extractors.Entry e : Extractors.ALL) {
				sinks.add(e.factory.create(results, file));
			}
			FileScanner.scan(temp, sinks);
			for (String key : Arrays.asList(
				"bitprintUrn", "sha1Urn", "md5Hex", "gitObjectUri", "crc32Hex", "sfv",
				"inetChecksumHex", "first16Hex", "last16Hex", "shebang"
			)) {
				assertNotNull("missing key " + key + " in " + results, results.get(key));
			}
			// Cross-extractor coherence: every extractor saw the same stream,
			// so first16 (file is 20 bytes: full head) starts where sha1-hex...
			// simpler coherence: prefix length sanity.
			assertEquals(32, results.get("first16Hex").length()); // 20-byte file -> all 16 leading bytes
			assertEquals(data.length < 16 ? data.length * 2 : 32, results.get("last16Hex").length());
		} finally {
			Files.deleteIfExists(temp);
		}
	}
}
