package net.nuke24.s46.c15007.sink;

import java.util.Map;
import java.util.Optional;

import net.nuke24.s46.c15007.util.Hex;

/** The first n bytes of the stream, hex-rendered under the given key. */
public final class FirstBytesSink implements ByteSink {
	private final byte[] head;
	private int filled = 0;
	private final String resultKey;
	private final Map<String, String> results;
	
	public FirstBytesSink(int n, String resultKey, Map<String, String> results) {
		this.head = new byte[n];
		this.resultKey = resultKey;
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			if (filled == head.length) return; // can't happen usefully; cheap early-out
			ByteSequence chunk = item.get();
			int take = Math.min(chunk.length(), head.length - filled);
			System.arraycopy(chunk.array(), chunk.offset(), head, filled, take);
			filled += take;
		} else {
			results.put(resultKey, Hex.encode(head, 0, filled));
		}
	}
}
