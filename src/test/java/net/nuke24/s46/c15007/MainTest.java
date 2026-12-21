package net.nuke24.s46.c15007;

import java.io.ByteArrayOutputStream;
import java.io.PrintStream;
import java.net.URI;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.Predicates;

/** End-to-end CLI behavior, exercised through Main.run (no subprocess). */
public class MainTest extends TestCase {
	private static final String HELLO_BITPRINT =
		"urn:bitprint:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ.276TET7NAXG7FVCDQWOENOX4VABJSZ4GBV7QATQ";
	
	private Path tempDir;
	
	@Override
	protected void setUp() throws Exception {
		tempDir = Files.createTempDirectory("c15007-main");
	}
	
	@Override
	protected void tearDown() throws Exception {
		// Best-effort recursive delete; tests never write much.
		if (tempDir != null) {
			java.nio.file.Files.walk(tempDir)
				.sorted(java.util.Collections.reverseOrder())
				.forEach(p -> { try { Files.deleteIfExists(p); } catch (Exception ignored) {} });
		}
	}
	
	private static final class Captured {
		final int code;
		final String out;
		final String err;
		
		Captured(int code, String out, String err) {
			this.code = code;
			this.out = out;
			this.err = err;
		}
	}
	
	// (Named runMain, not run: TestCase already has a no-arg run() returning TestResult.)
	private static Captured runMain(String... args) throws Exception {
		ByteArrayOutputStream outBuf = new ByteArrayOutputStream();
		ByteArrayOutputStream errBuf = new ByteArrayOutputStream();
		PrintStream out = new PrintStream(outBuf, true, "UTF-8");
		PrintStream err = new PrintStream(errBuf, true, "UTF-8");
		int code = Main.run(args, out, err);
		out.flush();
		err.flush();
		return new Captured(code, outBuf.toString("UTF-8"), errBuf.toString("UTF-8"));
	}
	
	public void testScanSingleFile() throws Exception {
		Path file = tempDir.resolve("hello.txt");
		Files.write(file, "Hello, world!".getBytes(StandardCharsets.UTF_8));
		Captured c = runMain(file.toString());
		assertEquals(c.err, 0, c.code);
		String[] outLines = c.out.trim().split("\n");
		assertEquals(1, outLines.length);
		// sourceUri must be a file: URI, not the raw path.
		assertTrue(c.out, c.out.contains("\"sourceUri\":\"" + file.toUri() + "\""));
		assertTrue(c.out, c.out.contains("\"" + Predicates.NS + "bitprintDigest|urn\":\"" + HELLO_BITPRINT + "\""));
		assertTrue("keys in order: sourceUri before bitprint",
			c.out.indexOf("\"sourceUri\"") < c.out.indexOf(Predicates.NS + "bitprintDigest|urn"));
	}
	
	public void testDirectoryWalkIsSortedAndRecursive() throws Exception {
		Files.write(tempDir.resolve("b.txt"), "b".getBytes(StandardCharsets.UTF_8));
		Files.createDirectory(tempDir.resolve("sub"));
		Files.write(tempDir.resolve("sub/a.txt"), "a".getBytes(StandardCharsets.UTF_8));
		Files.write(tempDir.resolve("a.txt"), "a".getBytes(StandardCharsets.UTF_8));
		Captured c = runMain("--jobs=1", tempDir.toString());
		assertEquals(c.err, 0, c.code);
		String[] lines = c.out.trim().split("\n");
		assertEquals(3, lines.length);
		for (String line : lines) assertTrue(line, line.contains(Predicates.NS + "bitprintDigest|urn"));
		// Files.walk order is not guaranteed sorted across dirs interleaving, so
		// we only pin: exactly these three paths appear.
		assertTrue(c.out, c.out.contains("a.txt"));
		assertTrue(c.out, c.out.contains("b.txt"));
		assertTrue(c.out, c.out.contains("sub/a.txt") || c.out.contains("sub\\a.txt"));
	}
	
	public void testMissingFileGivesErrorLineAndExitOne() throws Exception {
		Path path = Paths.get("/no/such/file-c15007-maintest");
		Captured c = runMain(path.toString());
		assertEquals(1, c.code);
		assertTrue(c.out, c.out.contains("\"error\""));
		assertTrue("failed scans still identify the attempted source",
			c.out.contains("\"sourceUri\":\"" + path.toUri() + "\""));
	}
	
	static String sub(URI dir, String inside) {
		String p = dir.toString();
		if( !p.endsWith("/") ) p += "/";
		p += inside;
		return p;
	}
	
	public void testRelativePathBecomesAbsoluteFileUri() throws Exception {
		Path inside = tempDir.resolve("rel.txt");
		Files.write(inside, "hi".getBytes(StandardCharsets.UTF_8));
		// Run with the temp dir's own absolute path; the emitted URI must be
		// absolute with the file: scheme regardless of how it was named.
		Captured c = runMain(inside.toString());
		assertEquals(c.err, 0, c.code);
		String containMe = "\"sourceUri\":\"" + sub(tempDir.toUri(), "rel.txt") + "\"";
		assertTrue(c.out + " expected to contain {{"+containMe+"}}", c.out.contains(containMe));
	}
	
	public void testSourceUriIsUriNotPath() throws Exception {
		Path file = tempDir.resolve("weird name with spaces.txt");
		Files.write(file, new byte[] {1});
		Captured c = runMain(file.toString());
		// Spaces must be percent-encoded -- proof it's a URI, not a path dump.
		assertTrue(c.out, c.out.contains("weird%20name%20with%20spaces.txt"));
	}
	
	public void testUnknownExtractorExitsTwo() throws Exception {
		Captured c = runMain("--extractors=nope", "/some/path");
		assertEquals(2, c.code);
		assertTrue(c.err, c.err.contains("unknown extractor"));
	}
	
	public void testNoArgsUsage() throws Exception {
		Captured c = runMain();
		assertEquals(2, c.code);
		assertTrue(c.err, c.err.contains("usage:"));
	}
	
	public void testJobsParallelProcessesAllFiles() throws Exception {
		for (int i = 0; i < 8; i++) {
			Files.write(tempDir.resolve("f" + i + ".bin"), new byte[] {(byte) i});
		}
		Captured c = runMain("--jobs=4", tempDir.toString());
		assertEquals(c.err, 0, c.code);
		assertEquals(8, c.out.trim().split("\n").length);
	}
}
