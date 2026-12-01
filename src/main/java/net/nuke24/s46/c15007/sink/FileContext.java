package net.nuke24.s46.c15007.sink;

import java.nio.file.Path;

/**
 * What a {@link ByteSink} may want to know about its input besides the
 * bytes: which file it is and how big. Some extractors need the size
 * before the stream starts (e.g. a git blob hash digests the header
 * {@code "blob <len>\0"} ahead of the content, so we must know len first;
 * see GitObjectSink).
 *
 * <p>Instances are immutable and cheap. The size is the stat'ed size at
 * scan start, or -1 if unknown (streaming from a pipe, say); extractors
 * that require a size should report no result when size() is negative.
 */
public final class FileContext {
	private final Path path;
	private final long size;
	
	public FileContext(Path path, long size) {
		this.path = path;
		this.size = size;
	}
	
	public Path path() { return path; }
	public long size() { return size; }
}
