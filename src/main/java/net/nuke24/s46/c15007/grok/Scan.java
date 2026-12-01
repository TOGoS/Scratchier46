package net.nuke24.s46.c15007.grok;

import java.io.IOException;
import java.io.InputStream;
import java.net.URI;
import java.nio.file.Files;
import java.nio.file.Path;

import net.nuke24.s46.c15007.FileScanner;
import net.nuke24.s46.c15007.sink.ByteSink;

/**
 * THE entry point: hand me a byte source, its context, and a grokker;
 * I build the sink, stream through it, forward end-of-input, and return
 * everything that landed in the results channel.
 *
 * <p>After grok() returns, the GrokResults are complete -- sinks finish
 * on the EOF marker which grok() guarantees to send exactly once on a
 * clean stream (and NOT to send if the input failed mid-way, so a
 * thrown IOException means "results may be missing", never "results are
 * final").
 */
public final class Scan {
	private Scan() {}
	
	public static GrokResults grok(InputStream in, ScanContext context, Grokker grokker)
		throws IOException {
		GrokResults results = new GrokResults();
		ByteSink sink = grokker.create(context, results);
		FileScanner.feed(in, sink);
		return results;
	}
	
	/**
	 * Construction convenience over the same single entry point: turns
	 * a file into (stream, context), groks, and pairs the results with
	 * the context (the sourceUri you'd want alongside them).
	 */
	public static ScanResult grokFile(Path path, Grokker grokker) throws IOException {
		URI uri = sourceUriOf(path);
		long size;
		try {
			size = Files.size(path);
		} catch (IOException e) {
			size = -1; // opening will probably fail too; grokkers requiring size report nothing
		}
		ScanContext context = new ScanContext(uri, size);
		try (InputStream in = Files.newInputStream(path)) {
			return new ScanResult(context, grok(in, context, grokker));
		}
	}
	
	/**
	 * A `file:` URI for a path: Path.toUri resolves relative paths
	 * against the CWD and percent-encodes, and notably does not require
	 * the file to exist; the fallback guards exotic providers.
	 */
	public static URI sourceUriOf(Path path) {
		try {
			return path.toUri();
		} catch (RuntimeException e) {
			return path.toAbsolutePath().toUri();
		}
	}
	
	/** A scan's answer plus what it was about. */
	public static final class ScanResult {
		public final ScanContext context;
		public final GrokResults results;
		
		public ScanResult(ScanContext context, GrokResults results) {
			this.context = context;
			this.results = results;
		}
	}
}
