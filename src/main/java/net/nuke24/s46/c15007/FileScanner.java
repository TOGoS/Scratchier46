package net.nuke24.s46.c15007;

import java.io.IOException;
import java.io.InputStream;
import java.util.Optional;

import net.nuke24.s46.c15007.sink.ByteSequence;
import net.nuke24.s46.c15007.sink.ByteSink;

/**
 * The driver: reads a stream in blocks, pushes each block through the
 * sink as a re-used {@link ByteSequence} view, and injects exactly one
 * end-of-input marker on clean completion (push-sinks rule 1: only the
 * driver ends the stream).
 *
 * <p>Multiple sinks? Compose first -- {@code Grokkers.all(...)} or an
 * explicit MultiByteSink; this class feeds exactly one sink, which is
 * the whole job.
 *
 * <p>On IOException mid-stream the marker is NOT sent: the input did
 * not end cleanly, and sinks that finalize on the marker must not
 * report partial results. The caller records the error instead.
 */
public final class FileScanner {
	public static final int BLOCK_SIZE = 64 * 1024;
	
	private FileScanner() {}
	
	public static void feed(InputStream in, ByteSink sink) throws IOException {
		byte[] buffer = new byte[BLOCK_SIZE];
		ByteSequence window = new ByteSequence(); // one view, re-set per block
		int got;
		while ((got = in.read(buffer)) != -1) {
			if (got == 0) continue; // read() returns 0 only in absurd cases; not an EOF marker
			window.set(buffer, 0, got);
			sink.accept(Optional.of(window));
		}
		sink.accept(Optional.empty());
	}
}
