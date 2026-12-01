package net.nuke24.s46.c15007;

import java.io.IOException;
import java.io.InputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.List;
import java.util.Optional;

import net.nuke24.s46.c15007.sink.ByteSequence;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.MultiByteSink;

/**
 * The driver: reads a stream in blocks, pushes each block through the
 * sinks as a re-used {@link ByteSequence} view, and injects exactly one
 * end-of-input marker on clean completion (push-sinks rule 1: only the
 * driver ends the stream).
 *
 * <p>On IOException mid-stream the marker is NOT sent: the file did not
 * end cleanly, and sinks that finalize results on the marker should not
 * report partial results. The caller records the error instead.
 */
public final class FileScanner {
	public static final int BLOCK_SIZE = 64 * 1024;
	
	private FileScanner() {}
	
	public static void scan(Path path, List<ByteSink> sinks) throws IOException {
		try (InputStream in = Files.newInputStream(path)) {
			feed(in, sinks);
		}
	}
	
	public static void feed(InputStream in, List<ByteSink> sinks) throws IOException {
		ByteSink sink = new MultiByteSink(sinks);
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
