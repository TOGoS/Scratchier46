package net.nuke24.s46.c15007.sink;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Optional;

import junit.framework.TestCase;

/**
 * The byte-specialized fan-out. Beyond ordering (tested generically in
 * MultiSinkTest), this pins the chunk-reuse interaction: every child sees
 * the SAME view instance, so children must read during accept().
 */
public class MultiByteSinkTest extends TestCase {
	/** Records a log of what it saw, snapshotting bytes on read. */
	private static class Recorder implements ByteSink {
		final List<String> log = new ArrayList<String>();
		final List<byte[]> snapshots = new ArrayList<byte[]>();
		int eofs = 0;
		
		public @Override void accept(Optional<ByteSequence> item) {
			if (item.isPresent()) {
				ByteSequence chunk = item.get();
				snapshots.add(chunk.copyBytes());
				log.add("chunk:" + chunk.length());
			} else {
				eofs++;
				log.add("eof");
			}
		}
	}
	
	public void testFanOutDeliversEveryChunkToEveryChild() {
		Recorder a = new Recorder();
		Recorder b = new Recorder();
		ByteSink multi = new MultiByteSink(Arrays.asList(a, b));
		
		multi.accept(Optional.of(ByteSequence.of(new byte[] {1, 2, 3})));
		multi.accept(Optional.of(ByteSequence.of(new byte[] {4})));
		multi.accept(Optional.empty());
		
		assertEquals(Arrays.asList("chunk:3", "chunk:1", "eof"), a.log);
		assertEquals(a.log, b.log);
		assertEquals(1, a.eofs);
		assertTrue(Arrays.equals(new byte[] {1, 2, 3}, a.snapshots.get(0)));
		assertTrue(Arrays.equals(new byte[] {4}, b.snapshots.get(1)));
	}
	
	public void testEmptyStreamStillGetsOneEof() {
		Recorder only = new Recorder();
		ByteSink multi = new MultiByteSink(only);
		multi.accept(Optional.empty());
		assertEquals(Arrays.asList("eof"), only.log);
	}
	
	public void testSameObjectIsForwardedToAllChildren() {
		List<ByteSequence> seen = new ArrayList<ByteSequence>();
		ByteSink capture = item -> { if (item.isPresent()) seen.add(item.get()); };
		ByteSequence shared = ByteSequence.of(new byte[] {1, 2});
		new MultiByteSink(capture, capture).accept(Optional.of(shared));
		assertEquals(2, seen.size());
		assertSame(shared, seen.get(0)); // zero-copy, as advertised
		assertSame(shared, seen.get(1));
	}
	
	public void testReusedBufferCorruptsStoredReferencesOnly() {
		// If the driver re-sets the view between pushes, snapshots taken
		// during accept() are correct while stored references drift. Pin the
		// documented asymmetry.
		byte[] buffer = {1, 2, 3};
		ByteSequence window = ByteSequence.of(buffer);
		Recorder snapper = new Recorder();
		List<ByteSequence> stored = new ArrayList<ByteSequence>();
		ByteSink storer = item -> { if (item.isPresent()) stored.add(item.get()); };
		
		ByteSink multi = new MultiByteSink(Arrays.asList(snapper, storer));
		multi.accept(Optional.of(window));
		buffer[0] = 99; // driver overwrites in place for the next block
		window.set(buffer, 0, 2);
		multi.accept(Optional.of(window));
		multi.accept(Optional.empty());
		
		assertEquals((byte) 1, snapper.snapshots.get(0)[0]); // snapshot was honest
		assertEquals((byte) 99, stored.get(0).at(0)); // stored reference drifted
	}
}
