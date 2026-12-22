package net.nuke24.s46.c15011;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.PrintStream;

import junit.framework.TestCase;
import net.nuke24.tscript34.p0010.ThrowingConsumer;

/** Backend name registry; no sockets involved. */
public class BackendsTest extends TestCase {
	public void testDefaultIsPrint() {
		assertEquals("print", Backends.DEFAULT_NAME);
	}
	
	public void testNamesListIncludesPrint() {
		assertTrue(Backends.names().contains("print"));
	}
	
	public void testCreatePrintBackend() {
		ThrowingConsumer<Packet, IOException> backend = Backends.create(
			Backends.DEFAULT_NAME,
			new PrintStream(new ByteArrayOutputStream())
		);
		assertTrue(backend instanceof TextPrintBackend);
	}
	
	public void testUnknownBackendIsRejected() {
		try {
			Backends.create("nope", new PrintStream(new ByteArrayOutputStream()));
			fail("Expected IllegalArgumentException for unknown backend name");
		} catch (IllegalArgumentException e) {
			assertTrue(e.getMessage().contains("nope"));
			assertTrue(e.getMessage().contains("print"));
		}
	}
}
