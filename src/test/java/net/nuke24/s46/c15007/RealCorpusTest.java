package net.nuke24.s46.c15007;

import java.io.File;
import java.io.IOException;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.FileContext;

/**
 * Integration vectors against real-world blobs from the TOGoS corpus,
 * identified by urn:bitprint (see scripts/fixtures.txt for provenance).
 *
 * <p>Every expected value was produced OUTSIDE this codebase: bitprints
 * and sha1 URNs are the corpus lists' own (music.txt /
 * 3DPrintingData.tef); gitObject hashes come from `git hash-object`;
 * crc32 and inetChecksum from an independent Python reimplementation;
 * md5 from md5sum; first/last bytes from od.
 *
 * <p>Gated: each test skips (prints SKIP, does not fail) when the
 * fixture is not present under fixtures/downloaded/ -- run
 * scripts/fetch-fixtures.sh (hash-verifying) or just `make test`.
 */
public class RealCorpusTest extends TestCase {
	private static Path fixture(String name) {
		String dir = System.getProperty("c15007.fixtures.dir", "fixtures/downloaded");
		File f = new File(dir, name);
		return f.isFile() ? f.toPath() : null;
	}
	
	private Map<String, String> scanOrSkip(String name) throws IOException {
		Path path = fixture(name);
		if (path == null) {
			System.out.println("SKIP " + getName() + ": fixture " + name
				+ " absent (run ./scripts/fetch-fixtures.sh)");
			return null;
		}
		Map<String, String> results = new LinkedHashMap<String, String>();
		FileContext file = new FileContext(path, path.toFile().length());
		List<ByteSink> sinks = new ArrayList<ByteSink>();
		for (Extractors.Entry entry : Extractors.ALL) {
			sinks.add(entry.factory.create(results, file));
		}
		FileScanner.scan(path, sinks);
		return results;
	}
	
	private void assertProps(Map<String, String> got, String... keyExpectedPairs) {
		if (got == null) return; // skipped
		for (int i = 0; i < keyExpectedPairs.length; i += 2) {
			String key = keyExpectedPairs[i];
			assertEquals(key, keyExpectedPairs[i + 1], got.get(key));
		}
	}
	
	// 4495-byte PNG; single Tiger leaf. Provenance: 3DPrintingData.tef
	// openscad-rendering-ref (also the file behind p1011 in the notes).
	public void testP1011Png() throws IOException {
		assertProps(scanOrSkip("p1011.png"),
			"bitprintUrn", "urn:bitprint:FHIS33VEV5U6XL4VKJ76ZUEZX4LVHYLR.TIZHKHEP5MNIU3IPP3TBKW3BX77PWIZU6EYHYVY",
			"sha1Urn", "urn:sha1:FHIS33VEV5U6XL4VKJ76ZUEZX4LVHYLR",
			"md5Hex", "dd70fade79252721dcd2f09942359051",
			"gitObjectUri", "x-git-object:59deb1c48dd2ce20d9ff9cbbba65471705b556ff",
			"crc32Hex", "e608fb7a",
			"inetChecksumHex", "2f98",
			"first16Hex", "89504e470d0a1a0a0000000d49484452",
			"last16Hex", "654f6fb10000000049454e44ae426082",
			"imageFormat", "png",
			"imageDimensions", "256px,256px",
			"sfv", "-435618950"
		);
	}
	
	// 11.6 MB mp3, ID3v2-prefixed and ID3v1-suffixed; multi-layer Tiger tree.
	// Provenance: music.txt.
	public void testMulkerMp3() throws IOException {
		Map<String, String> r = scanOrSkip("TOGoS-Mulker_9.mp3");
		assertProps(r,
			"bitprintUrn", "urn:bitprint:N5U7NQFEGGLXFTUUNU7RJVJDMZSYZPCB.33XCC3M4FPWA7VC5IEZYPBZVVUEACSN7E6EYWGQ",
			"sha1Urn", "urn:sha1:N5U7NQFEGGLXFTUUNU7RJVJDMZSYZPCB",
			"md5Hex", "0842a94a222777ff917b0f6a0b9c4051",
			"gitObjectUri", "x-git-object:d8de783a5ea7eef4b27602eff8c23f01e55a6362",
			"crc32Hex", "5415b202",
			"inetChecksumHex", "0975",
			"first16Hex", "fffb9004000000000000000000000000",
			"last16Hex", "00000000000000000000000000000012"
		);
		if (r != null) {
			// This one carries ID3v1 (tail) only -- the ID3v2 sink must not
			// false-positive on the raw frame sync leading the file.
			assertEquals(null, r.get("id3.title"));
		}
	}
	
	// 5 MB mp3 with a genuine ID3v2.4 tag (UTF-8 text frames, no unsync/ext).
	// Provenance: music.txt; values cross-checked against a Python parse.
	public void testPhangheiserMp3() throws IOException {
		assertProps(scanOrSkip("TOGoS-Phangheiser_2021.0.7.mp3"),
			"bitprintUrn", "urn:bitprint:FRFDZRQDVEEGKZ6RL7XMNYH7UVDDY2XH.Q445DUOG4J2TPZSMF7E43GQG54D74MNVKOT7GVQ",
			"id3v2.TIT2", "Phangheiser 2021.0.7",
			"id3.title", "Phangheiser 2021.0.7",
			"id3v2.TPE1", "TOGoS",
			"id3.artist", "TOGoS",
			"id3v2.TCON", "Progressive Techno",
			"id3.genre", "Progressive Techno",
			"id3v2.TDRC", "2022-10-08",
			"id3.year", "2022-10-08",
			"id3v2.TSSE", "Lavf58.29.100",
			"sfv", "-285043564"
		);
	}
	
	// 11.5 MB ogg. Provenance: music.txt.
	public void testMulkerOgg() throws IOException {
		assertProps(scanOrSkip("TOGoS-Mulker_12.ogg"),
			"bitprintUrn", "urn:bitprint:3RKJ4GVTGXZLP2AY6A4T5JRLJVAZBJQH.B7WY24VF6GLICYD2AAITC6SO7TX4LWLH3XOIJ3Y",
			"gitObjectUri", "x-git-object:c9c41dc9d4070f1a697946eb519d78d2b25b6903",
			"crc32Hex", "c3422efa",
			"inetChecksumHex", "20e6",
			"first16Hex", "4f67675300020000000000000000b075"
		);
	}
	
	// 127 MB wav -- deepest Tiger tree in the fixture set. Provenance: music.txt.
	public void testStreamyWav() throws IOException {
		assertProps(scanOrSkip("TOGoS-Streamy-beta4.wav"),
			"bitprintUrn", "urn:bitprint:62PVGRRAHHXG44V6VHDQSHHDDKWZYGHY.FI5RUVWEBOUBT467Z6J2XFBDKECA2VIVO6O6WIA",
			"gitObjectUri", "x-git-object:1cf3a9be721979e495feb2fea076f41aed67ddc1",
			"crc32Hex", "db0694c7",
			"inetChecksumHex", "4e0e",
			"first16Hex", "524946465406920757415645666d7420"
		);
	}
	
	// ASCII STL ("OpenSCAD Model\n"). Provenance: 3DPrintingData.tef.
	public void testP1060Stl() throws IOException {
		Map<String, String> results = scanOrSkip("p1060-TGx7.stl");
		assertProps(results,
			"bitprintUrn", "urn:bitprint:R7AGQHKFTNMWJQ352KZS4W4FSYH3KJFO.BGAOZL4H7UPECXJTRCLJXSYJDBY6LHLQY33NPTI",
			"gitObjectUri", "x-git-object:60c55b42db94cd9b4a2be72a8610dad097736d3a",
			"crc32Hex", "84b9d870",
			"inetChecksumHex", "8db3",
			"first16Hex", "4f70656e53434144204d6f64656c0a00"
		);
	}
}
