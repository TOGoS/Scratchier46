package net.nuke24.s46.c15011;

import java.io.ByteArrayOutputStream;
import java.io.PrintStream;
import java.nio.charset.StandardCharsets;

import junit.framework.TestCase;

/**
 * CLI argument handling through Main.run.  Only error and help paths
 * are exercised here: a run with a valid port would bind a socket and
 * listen forever, which no unit test should do.
 */
public class MainTest extends TestCase {
	private ByteArrayOutputStream outBytes;
	private ByteArrayOutputStream errBytes;
	private PrintStream out;
	private PrintStream err;
	
	@Override
	protected void setUp() throws Exception {
		outBytes = new ByteArrayOutputStream();
		errBytes = new ByteArrayOutputStream();
		out = new PrintStream(outBytes, true, "UTF-8");
		err = new PrintStream(errBytes, true, "UTF-8");
	}
	
	private int runMain(String... args) {
		return Main.run(args, out, err);
	}
	
	private String outText() {
		return new String(outBytes.toByteArray(), StandardCharsets.UTF_8);
	}
	
	private String errText() {
		return new String(errBytes.toByteArray(), StandardCharsets.UTF_8);
	}
	
	public void testHelpExitsZeroAndPrintsUsageToStdout() {
		assertEquals(0, runMain("--help"));
		assertTrue(outText().contains("usage:"));
		assertTrue(errText().isEmpty());
	}
	
	public void testMissingPortIsUsageError() {
		assertEquals(2, runMain());
		assertTrue(errText().contains("usage:"));
	}
	
	public void testUnparseablePortIsUsageError() {
		assertEquals(2, runMain("not-a-port"));
		assertTrue(errText().contains("Not a port number"));
	}
	
	public void testPortOutOfRangeIsUsageError() {
		assertEquals(2, runMain("65536"));
		assertTrue(errText().contains("out of range"));
	}
	
	public void testUnknownOptionIsUsageError() {
		assertEquals(2, runMain("--frobnicate", "9999"));
		assertTrue(errText().contains("Unknown option"));
	}
	
	public void testExtraPositionalArgIsUsageError() {
		assertEquals(2, runMain("9999", "10000"));
		assertTrue(errText().contains("Unexpected extra argument"));
	}
	
	public void testUnknownBackendFailsBeforeBinding() {
		// Deliberately a plausible port: the backend name is checked
		// before any socket is opened, so this must still return 2.
		assertEquals(2, runMain("--backend=nope", "9999"));
		assertTrue(errText().contains("nope"));
	}
	
	public void testUnresolvableBindAddressIsUsageError() {
		assertEquals(2, runMain("--bind=no.such.host.invalid", "9999"));
		assertTrue(errText().contains("Unrecognized bind address"));
	}
}
