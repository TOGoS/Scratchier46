package net.nuke24.s46.c15011;

import java.io.ByteArrayOutputStream;
import java.io.PrintStream;
import java.net.Inet6Address;
import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;

import junit.framework.TestCase;

/**
 * CLI argument handling through Main.run.  Only error and help paths
 * are exercised here: a run with a valid bind would open a socket
 * and listen forever, which no unit test should do.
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
	
	public void testMissingBindIsUsageError() {
		assertEquals(2, runMain());
		assertTrue(errText().contains("Missing required --bind"));
		assertTrue(errText().contains("usage:"));
	}
	
	public void testStrayPositionalArgIsUsageError() {
		// The old positional-port form is gone; anything unflagged is stray.
		assertEquals(2, runMain("9999"));
		assertTrue(errText().contains("Unexpected extra argument"));
	}
	
	public void testBindWithoutPortIsRejected() {
		assertEquals(2, runMain("--bind=127.0.0.1"));
		assertTrue(errText().contains("Bad --bind"));
	}
	
	public void testUnbracketedIpv6BindIsRejected() {
		assertEquals(2, runMain("--bind=::1:9999"));
		assertTrue(errText().contains("Bad --bind"));
	}
	
	public void testEmptyHostBindIsRejected() {
		assertEquals(2, runMain("--bind=:9999"));
		assertTrue(errText().contains("Bad --bind"));
	}
	
	public void testNonNumericBindPortIsRejected() {
		assertEquals(2, runMain("--bind=127.0.0.1:abc"));
		assertTrue(errText().contains("Not a port number"));
	}
	
	public void testOutOfRangeBindPortIsRejected() {
		assertEquals(2, runMain("--bind=*:70000"));
		assertTrue(errText().contains("out of range"));
	}
	
	public void testSecondBindIsRejectedForNow() {
		assertEquals(2, runMain("--bind=*:9999", "--bind=*:9998"));
		assertTrue(errText().contains("Only one --bind"));
	}
	
	public void testUnknownOptionIsUsageError() {
		assertEquals(2, runMain("--frobnicate", "--bind=*:9999"));
		assertTrue(errText().contains("Unknown option"));
	}
	
	public void testUnknownBackendFailsBeforeBinding() {
		// Deliberately a valid bind: the backend name is checked
		// before any socket is opened, so this must still return 2.
		assertEquals(2, runMain("--backend=nope", "--bind=*:9999"));
		assertTrue(errText().contains("nope"));
	}
	
	public void testParseWildcardBind() {
		InetSocketAddress bindPoint = Main.parseBindSpec("*:9999");
		assertEquals(9999, bindPoint.getPort());
		assertTrue(bindPoint.getAddress().isAnyLocalAddress());
	}
	
	public void testParseIpv4Bind() {
		InetSocketAddress bindPoint = Main.parseBindSpec("127.0.0.1:8888");
		assertEquals(8888, bindPoint.getPort());
		assertEquals("127.0.0.1", bindPoint.getAddress().getHostAddress());
	}
	
	public void testParseBracketedIpv6Bind() {
		InetSocketAddress bindPoint = Main.parseBindSpec("[::1]:8888");
		assertEquals(8888, bindPoint.getPort());
		assertTrue(bindPoint.getAddress() instanceof Inet6Address);
		assertTrue(bindPoint.getAddress().isLoopbackAddress());
	}
	
	public void testParseHostnameBind() {
		// "localhost" resolves via the hosts file; no external network.
		InetSocketAddress bindPoint = Main.parseBindSpec("localhost:7777");
		assertEquals(7777, bindPoint.getPort());
		assertTrue(bindPoint.getAddress().isLoopbackAddress());
	}
}
