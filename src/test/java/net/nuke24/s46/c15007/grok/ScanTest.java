package net.nuke24.s46.c15007.grok;

import java.io.ByteArrayInputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.URI;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Arrays;
import java.util.Optional;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.sink.ByteSequence;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.Crc32Sink;
import net.nuke24.s46.c15007.sink.Sink;

/** Grokkers.all composes; Scan is the one true entry point. */
public class ScanTest extends TestCase {
	private static final byte[] HELLO = "Hello, world!".getBytes(StandardCharsets.UTF_8);
	
	public void testComposedGrokkerFansToAllChannels() throws IOException {
		Grokker g = Grokkers.all(
			(context, results) -> new Crc32Sink(results),
			(context, results) -> new ByteSink() {
				public void accept(Optional<ByteSequence> item) {
					if (!item.isPresent()) results.accept(Predicates.SHEBANG.result("custom"));
				}
			}
		);
		GrokResults bag = Scan.grok(new ByteArrayInputStream(HELLO),
			new ScanContext(URI.create("data:,Hello"), -1), g);
		assertEquals(0xebe6c6e6L, (long) bag.value(Predicates.CRC32)); // crc32("Hello, world!")
		assertEquals("custom", bag.value(Predicates.SHEBANG));
	}
	
	public void testGrokkerSeesItsContext() throws IOException {
		final long[] seen = {-99};
		Grokker g = (context, results) -> {
			seen[0] = context.size();
			return item -> {};
		};
		Scan.grok(new ByteArrayInputStream(HELLO),
			new ScanContext(URI.create("data:,"), 13), g);
		assertEquals(13, seen[0]);
	}
	
	public void testGrokFileRoundTripsToTypedResults() throws Exception {
		Path temp = Files.createTempFile("c15007-scan", ".txt");
		try {
			Files.write(temp, HELLO);
			Scan.ScanResult r = Scan.grokFile(temp, Grokkers.all(
				(context, results) -> new Crc32Sink(results)
			));
			assertEquals(temp.toUri(), r.context.sourceUri());
			assertEquals(HELLO.length, r.context.size());
			assertEquals(0xebe6c6e6L, (long) r.results.value(Predicates.CRC32)); // crc32("Hello, world!")
		} finally {
			Files.deleteIfExists(temp);
		}
	}
	
	public void testMissingFileThrowsFromGrokFile() {
		try {
			Scan.grokFile(java.nio.file.Paths.get("/no/such/file-c15007-scantest"),
				(context, results) -> item -> {});
			fail("should throw");
		} catch (IOException expected) {}
	}
	
	public void testMidStreamFailurePropagatesWithoutResults() {
		InputStream broken = new InputStream() {
			int n = 0;
			@Override public int read() throws IOException {
				if (n++ >= 100) throw new IOException("disk died");
				return 'x';
			}
		};
		try {
			Scan.grok(broken, new ScanContext(URI.create("data:,"), -1),
				(context, results) -> new Crc32Sink(results));
			fail("IOException should propagate");
		} catch (IOException expected) {}
		// (the bag is unreachable on failure; the contract is that sinks
		// never saw the marker, so nothing half-finalized escaped)
	}
	
	public void testSinkIsConsumerCompatible() {
		// The generic plumbing stays interop-friendly: a plain lambda
		// satisfies ByteSink, and Sink<T> accepts Consumer-shaped code.
		Sink<String> s = item -> {};
		assertNotNull(s);
	}
}
