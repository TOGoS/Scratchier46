package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.GrokResultKey;

/**
 * The last n bytes of the stream (fewer if the stream was shorter),
 * pushed as a byte[] in stream order. Keeps a fixed ring buffer, so
 * memory stays O(n) regardless of file size.
 */
public final class LastBytesSink implements ByteSink {
	private final byte[] ring;
	private int writePos = 0; // index in ring where the NEXT byte goes
	private int filled = 0;   // valid suffix length, saturating at ring.length
	private final GrokResultKey<byte[]> resultKey;
	private final Consumer<GrokResult<?>> results;
	
	public LastBytesSink(int n, GrokResultKey<byte[]> resultKey, Consumer<GrokResult<?>> results) {
		if (n < 1) throw new IllegalArgumentException("n must be >= 1");
		this.ring = new byte[n];
		this.resultKey = resultKey;
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent()) {
			byte[] exact = new byte[filled];
			int start = Math.floorMod(writePos - filled, ring.length);
			for (int i = 0; i < filled; i++) {
				exact[i] = ring[Math.floorMod(start + i, ring.length)];
			}
			results.accept(resultKey.result(exact));
			return;
		}
		ByteSequence chunk = item.get();
		byte[] a = chunk.array();
		int off = chunk.offset();
		int len = chunk.length();
		if (len == 0) return;
		// Only the final up-to-ring.length bytes can survive in the ring;
		// skip straight past the rest.
		int skip = Math.max(0, len - ring.length);
		int src = off + skip;
		int srcLen = len - skip;
		int first = Math.min(srcLen, ring.length - writePos);
		System.arraycopy(a, src, ring, writePos, first);
		System.arraycopy(a, src + first, ring, 0, srcLen - first);
		writePos = (writePos + srcLen) % ring.length;
		filled = Math.min(filled + srcLen, ring.length);
	}
}
