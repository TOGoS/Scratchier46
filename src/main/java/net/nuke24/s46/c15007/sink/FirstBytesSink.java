package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.GrokResultKey;

/** The first n bytes of the stream, pushed as a byte[] window. */
public final class FirstBytesSink implements ByteSink {
	private final byte[] head;
	private int filled = 0;
	private final GrokResultKey<byte[]> resultKey;
	private final Consumer<GrokResult<?>> results;
	
	public FirstBytesSink(int n, GrokResultKey<byte[]> resultKey, Consumer<GrokResult<?>> results) {
		this.head = new byte[n];
		this.resultKey = resultKey;
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			if (filled == head.length) return; // cheap early-out
			ByteSequence chunk = item.get();
			int take = Math.min(chunk.length(), head.length - filled);
			System.arraycopy(chunk.array(), chunk.offset(), head, filled, take);
			filled += take;
		} else {
			byte[] exact = new byte[filled];
			System.arraycopy(head, 0, exact, 0, filled);
			results.accept(resultKey.result(exact));
		}
	}
}
