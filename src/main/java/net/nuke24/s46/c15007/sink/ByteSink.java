package net.nuke24.s46.c15007.sink;

/**
 * A push-sink over byte chunks: {@code Optional.of(chunk)} per chunk,
 * {@code Optional.empty()} once at end of input (see {@link Sink} for the
 * general contract).
 *
 * <p><b>The one gotcha, which no type can express: do NOT store the
 * ByteSequence, its backing array, or any window into them -- the driver
 * re-uses them, so the bytes will literally change under your feet after
 * accept() returns.</b> The reference (and its contents) are valid only
 * during the call. Copy anything you want to retain
 * ({@link ByteSequence#copyBytes()}). Digest-style sinks that update
 * eagerly and keep no reference are naturally safe.
 *
 * <p>This sub-interface exists purely as the documented home of that
 * warning; Java has no readonly byte[] to express it in, and a plain
 * {@code Sink<ByteSequence>} would give the contract nowhere to live.
 */
@FunctionalInterface
public interface ByteSink extends Sink<ByteSequence> {
}

