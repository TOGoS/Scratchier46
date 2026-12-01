package net.nuke24.s46.c15007;

import java.io.File;
import java.io.IOException;
import java.nio.file.Path;
import java.util.Map;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.Grokker;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.grok.Scan;
import net.nuke24.s46.c15007.output.JsonRenderer;

/**
 * Integration vectors against real-world blobs from the TOGoS corpus,
 * identified by urn:bitprint (see scripts/fixtures.txt for provenance).
 *
 * <p>Every expected value was produced OUTSIDE this codebase: bitprints
 * and sha1 URNs are the corpus lists' own (music.txt /
 * 3DPrintingData.tef); gitObject hashes come from `git hash-object`;
 * crc32 and inetChecksum from an independent Python reimplementation;
 * md5 from md5sum; first/last bytes from od. Assertions run against
 * the RENDERED (predicate-URI-keyed) JSON fields -- which is what
 * downstream tools would consume.
 *
 * <p>Gated: each test skips (prints SKIP, does not fail) when the
 * fixture is not present under fixtures/downloaded/ -- run
 * scripts/fetch-fixtures.sh (hash-verifying) or just `make test`.
 */
public class RealCorpusTest extends TestCase {
	private static final String NS = Predicates.NS;
	
	private static final Grokker EVERYTHING = Extractors.select(java.util.Arrays.asList("all"));
	
	private Path fixture(String name) {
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
		return JsonRenderer.render(Scan.grokFile(path, EVERYTHING).results);
	}
	
	private void assertProps(Map<String, String> got, String... keyExpectedPairs) {
		if (got == null) return; // skipped
		for (int i = 0; i < keyExpectedPairs.length; i += 2) {
			String key = keyExpectedPairs[i];
			assertEquals(key, keyExpectedPairs[i + 1], got.get(key));
		}
	}
	
	// 4495-byte PNG; single Tiger leaf. Provenance: 3DPrintingData.tef.
	public void testP1011Png() throws IOException {
		assertProps(scanOrSkip("p1011.png"),
			NS + "bitprint|urn", "urn:bitprint:FHIS33VEV5U6XL4VKJ76ZUEZX4LVHYLR.TIZHKHEP5MNIU3IPP3TBKW3BX77PWIZU6EYHYVY",
			NS + "sha1Digest|urn", "urn:sha1:FHIS33VEV5U6XL4VKJ76ZUEZX4LVHYLR",
			NS + "md5Digest|hex", "dd70fade79252721dcd2f09942359051",
			NS + "gitObjectDigest|x-git-object", "x-git-object:59deb1c48dd2ce20d9ff9cbbba65471705b556ff",
			NS + "crc32|hex", "e608fb7a",
			NS + "crc32|signedDecimal", "-435618950",
			NS + "inetChecksum|hex", "2f98",
			NS + "first16Bytes|hex", "89504e470d0a1a0a0000000d49484452",
			NS + "last16Bytes|hex", "654f6fb10000000049454e44ae426082",
			NS + "imageFormat", "png",
			NS + "imageDimensions", "256px,256px"
		);
	}
	
	// 11.6 MB mp3, ID3v1-suffixed and frame-sync-prefixed; multi-layer tree.
	// Provenance: music.txt.
	public void testMulkerMp3() throws IOException {
		Map<String, String> r = scanOrSkip("TOGoS-Mulker_9.mp3");
		assertProps(r,
			NS + "bitprint|urn", "urn:bitprint:N5U7NQFEGGLXFTUUNU7RJVJDMZSYZPCB.33XCC3M4FPWA7VC5IEZYPBZVVUEACSN7E6EYWGQ",
			NS + "gitObjectDigest|x-git-object", "x-git-object:d8de783a5ea7eef4b27602eff8c23f01e55a6362",
			NS + "crc32|hex", "5415b202",
			NS + "crc32|signedDecimal", "1410707970",
			NS + "inetChecksum|hex", "0975",
			NS + "first16Bytes|hex", "fffb9004000000000000000000000000",
			NS + "last16Bytes|hex", "00000000000000000000000000000012"
		);
		if (r != null) {
			// ID3v1 tail only -- the ID3v2 sink must not false-positive on
			// the raw frame sync, and v1 isn't its remit.
			assertEquals(null, r.get(NS + "id3v2.TIT2"));
			assertEquals(null, r.get(NS + "id3.title"));
		}
	}
	
	// 5 MB mp3 with a genuine ID3v2.4 tag; python cross-parse agrees.
	// Provenance: music.txt.
	public void testPhangheiserMp3() throws IOException {
		assertProps(scanOrSkip("TOGoS-Phangheiser_2021.0.7.mp3"),
			NS + "bitprint|urn", "urn:bitprint:FRFDZRQDVEEGKZ6RL7XMNYH7UVDDY2XH.Q445DUOG4J2TPZSMF7E43GQG54D74MNVKOT7GVQ",
			NS + "id3v2.TIT2", "Phangheiser 2021.0.7",
			NS + "id3.title", "Phangheiser 2021.0.7",
			NS + "id3v2.TPE1", "TOGoS",
			NS + "id3.artist", "TOGoS",
			NS + "id3v2.TCON", "Progressive Techno",
			NS + "id3.genre", "Progressive Techno",
			NS + "id3v2.TDRC", "2022-10-08",
			NS + "id3.year", "2022-10-08",
			NS + "id3v2.TSSE", "Lavf58.29.100",
			NS + "crc32|signedDecimal", "-285043564"
		);
	}
	
	// 11.5 MB ogg. Provenance: music.txt.
	public void testMulkerOgg() throws IOException {
		assertProps(scanOrSkip("TOGoS-Mulker_12.ogg"),
			NS + "bitprint|urn", "urn:bitprint:3RKJ4GVTGXZLP2AY6A4T5JRLJVAZBJQH.B7WY24VF6GLICYD2AAITC6SO7TX4LWLH3XOIJ3Y",
			NS + "gitObjectDigest|x-git-object", "x-git-object:c9c41dc9d4070f1a697946eb519d78d2b25b6903",
			NS + "crc32|hex", "c3422efa",
			NS + "inetChecksum|hex", "20e6",
			NS + "first16Bytes|hex", "4f67675300020000000000000000b075"
		);
	}
	
	// 127 MB wav -- deepest Tiger tree in the fixture set.
	// Provenance: music.txt.
	public void testStreamyWav() throws IOException {
		assertProps(scanOrSkip("TOGoS-Streamy-beta4.wav"),
			NS + "bitprint|urn", "urn:bitprint:62PVGRRAHHXG44V6VHDQSHHDDKWZYGHY.FI5RUVWEBOUBT467Z6J2XFBDKECA2VIVO6O6WIA",
			NS + "gitObjectDigest|x-git-object", "x-git-object:1cf3a9be721979e495feb2fea076f41aed67ddc1",
			NS + "crc32|hex", "db0694c7",
			NS + "inetChecksum|hex", "4e0e",
			NS + "first16Bytes|hex", "524946465406920757415645666d7420"
		);
	}
	
	// ASCII STL ("OpenSCAD Model\n"). Provenance: 3DPrintingData.tef.
	public void testP1060Stl() throws IOException {
		assertProps(scanOrSkip("p1060-TGx7.stl"),
			NS + "bitprint|urn", "urn:bitprint:R7AGQHKFTNMWJQ352KZS4W4FSYH3KJFO.BGAOZL4H7UPECXJTRCLJXSYJDBY6LHLQY33NPTI",
			NS + "gitObjectDigest|x-git-object", "x-git-object:60c55b42db94cd9b4a2be72a8610dad097736d3a",
			NS + "crc32|hex", "84b9d870",
			NS + "inetChecksum|hex", "8db3",
			NS + "first16Bytes|hex", "4f70656e53434144204d6f64656c0a00"
		);
	}
}
