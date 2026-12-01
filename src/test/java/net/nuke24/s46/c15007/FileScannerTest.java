package net.nuke24.s46.c15007;

import java.io.ByteArrayInputStream;
import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Arrays;
import java.util.Optional;
import java.util.Random;

import junit.framework.TestCase;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.sink.ByteSequence;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.DigestSink;
import net.nuke24.s46.c15007.hash.BitprintDigest;

/** The driver loop: block feeding, the single end marker, error behavior. */
public class FileScannerTest extends TestCase {
	/** Snapshot-onto-private-storage sink: correct under buffer re-use. */
	private static class Accumulator implements ByteSink {
		final ByteArrayOutputStream out = new ByteArrayOutputStream();
		int chunks = 0;
		int eofs = 0;
		
		public @Override void accept(Optional<ByteSequence> item) {
			if (item.isPresent()) {
				ByteSequence chunk = item.get();
				out.write(chunk.array(), chunk.offset(), chunk.length());
				chunks++;
			} else {
				eofs++;
			}
		}
	}
	
	/** Delivers `budget` bytes of `delegate`, then fails like a dying disk. */
	private static class TruncatedStream extends InputStream {
		private final InputStream delegate;
		private int budget;
		
		TruncatedStream(InputStream delegate, int budget) {
			this.delegate = delegate;
			this.budget = budget;
		}
		
		private static IOException boom() {
			return new IOException("simulated disk error");
		}
		
		@Override
		public int read() throws IOException {
			if (budget <= 0) throw boom();
			int b = delegate.read();
			if (b >= 0) budget--;
			return b;
		}
		
		@Override
		public int read(byte[] b, int off, int len) throws IOException {
			if (budget <= 0) throw boom();
			int got = delegate.read(b, off, Math.min(len, budget));
			if (got > 0) budget -= got;
			return got;
		}
	}
	
	private static byte[] pseudoRandom(int length) {
		byte[] data = new byte[length];
		new Random(20261201L).nextBytes(data);
		return data;
	}
	
	public void testFeedDeliversWholeStreamThenOneEof() throws IOException {
		byte[] data = pseudoRandom(FileScanner.BLOCK_SIZE * 5 + 999);
		Accumulator acc = new Accumulator();
		FileScanner.feed(new ByteArrayInputStream(data), acc);
		assertTrue("multi-block stream should arrive in >1 chunk", acc.chunks > 1);
		assertEquals(1, acc.eofs);
		assertTrue(Arrays.equals(data, acc.out.toByteArray()));
	}
	
	public void testEmptyStreamStillTerminates() throws IOException {
		Accumulator acc = new Accumulator();
		FileScanner.feed(new ByteArrayInputStream(new byte[0]), acc);
		assertEquals(0, acc.chunks);
		assertEquals(1, acc.eofs);
	}
	
	public void testMidStreamFailureSendsNoEndMarker() throws IOException {
		byte[] data = pseudoRandom(FileScanner.BLOCK_SIZE * 3);
		Accumulator acc = new Accumulator();
		try {
			FileScanner.feed(new TruncatedStream(new ByteArrayInputStream(data), FileScanner.BLOCK_SIZE + 10), acc);
			fail("should have propagated the IOException");
		} catch (IOException expected) {}
		assertEquals("failed stream must not deliver the end marker", 0, acc.eofs);
		assertTrue("some data should have arrived before the failure", acc.chunks >= 1);
	}
	
	public void testBitprintAcrossBlocksMatchesWholeInputOracle() {
		// Oracle: BitprintDigest over the whole array in one update().
		// Subject: the chunked driver path through DigestSink. (Tiger
		// correctness itself is HashKnownAnswersTest's problem.)
		byte[] data = pseudoRandom(FileScanner.BLOCK_SIZE * 2 + 777);
		BitprintDigest oracle = new BitprintDigest();
		oracle.update(data);
		byte[] expected = oracle.digest();
		
		GrokResults results = new GrokResults();
		try {
			FileScanner.feed(new ByteArrayInputStream(data),
				new DigestSink(new BitprintDigest(), Predicates.BITPRINT, results));
		} catch (IOException e) {
			fail(e.toString());
		}
		assertTrue(Arrays.equals(expected, results.value(Predicates.BITPRINT)));
	}
}
