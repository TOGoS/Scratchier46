package net.nuke24.s46.c15007.sink;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Optional;

/**
 * The simplest way to run several sinks over one stream: forward every
 * item -- data and end-of-input marker alike -- to each child, in
 * construction order.
 *
 * <p>The end marker is passed to every child exactly once, after all
 * children have seen every data item. If a child throws, later children
 * see neither the failing item nor the end marker; drivers are expected
 * to treat that scan as failed rather than to resurrect the pipeline.
 */
public class MultiSink<T> implements Sink<T> {
	private final List<Sink<T>> children;
	
	// @SafeVarargs would be ideal but is ignored on a non-final constructor
	// until Java 9; we target Java 8, and the array is never retained (the
	// delegating constructor copies it), so suppressing both lints is honest.
	@SuppressWarnings({"varargs", "unchecked"})
	public MultiSink(Sink<T>... children) {
		this(Arrays.asList(children));
	}
	
	public MultiSink(List<Sink<T>> children) {
		// Defensive copy: the caller's list is not ours to freeze.
		this.children = new ArrayList<Sink<T>>(children);
	}
	
	public @Override void accept(Optional<T> item) {
		for (Sink<T> child : children) {
			child.accept(item);
		}
	}
}
