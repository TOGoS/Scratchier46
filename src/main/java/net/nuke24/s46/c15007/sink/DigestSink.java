package net.nuke24.s46.c15007.sink;

import java.security.MessageDigest;
import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.GrokResultKey;

/**
 * The MessageDigest wrapper: a {@link ByteSink} that eagerly folds each
 * chunk into a digest (never retaining the re-used buffer, per the
 * ByteSink contract) and on end-of-input pushes the RAW digest bytes
 * under the given predicate key.
 *
 * <p>No rendering here -- hex/base32/URN spellings are presentation
 * concerns (see JsonRenderer), which is what lets one digest answer
 * several encodings.
 */
public final class DigestSink implements ByteSink {
	private final MessageDigest digest;
	private final GrokResultKey<byte[]> resultKey;
	private final Consumer<GrokResult<?>> results;
	
	public DigestSink(MessageDigest digest, GrokResultKey<byte[]> resultKey, Consumer<GrokResult<?>> results) {
		this.digest = digest;
		this.resultKey = resultKey;
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			ByteSequence chunk = item.get();
			digest.update(chunk.array(), chunk.offset(), chunk.length());
			// (We must NOT keep `chunk` or its array; the driver re-uses them.)
		} else {
			results.accept(resultKey.result(digest.digest()));
		}
	}
}
