package net.nuke24.s46.c15007.grok;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.MultiByteSink;

/**
 * Construction utilities for composing Grokkers -- not a facade: every
 * composed grokker is still just a Grokker, consumed by the single
 * entry point {@link Scan#grok}.
 */
public final class Grokkers {
	private Grokkers() {}
	
	// (Grokker is non-generic, so its array is reifiable: no heap
	// pollution possible and no @SafeVarargs needed.)
	public static Grokker all(Grokker... grokkers) {
		return all(Arrays.asList(grokkers));
	}
	
	/**
	 * Fans the byte stream out to every child's sink; all children push
	 * their results into the same channel. The MultiSink itself never
	 * learns about results -- fan-out is bytes-only, exactly as before.
	 */
	public static Grokker all(List<Grokker> grokkers) {
		final List<Grokker> mine = new ArrayList<Grokker>(grokkers);
		return new Grokker() {
			public ByteSink create(ScanContext context, Consumer<GrokResult<?>> results) {
				List<ByteSink> sinks = new ArrayList<ByteSink>();
				for (Grokker g : mine) sinks.add(g.create(context, results));
				return new MultiByteSink(sinks);
			}
		};
	}
}
