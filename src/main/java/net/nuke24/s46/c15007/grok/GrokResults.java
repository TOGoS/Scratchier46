package net.nuke24.s46.c15007.grok;

import java.util.LinkedHashMap;
import java.util.Map;
import java.util.function.Consumer;

/**
 * What one grok run collects: predicate -> natural-typed value.
 *
 * <p>Doubles as the results Consumer a Grokker pushes into (it
 * implements the interface), so the plumbing is one object with no
 * adapter. Insertion order is preserved for renderers that prefer
 * discovery order over table order.
 *
 * <p>Duplicate predicates throw: two sinks claiming the same fact about
 * one stream is a bug we want to hear about. (Per architect: throwing
 * is for implementation simplicity, not principle -- a merge policy can
 * be revisited later; e.g. sinks emitting multi-valued facts should
 * fold them internally before pushing.)
 */
public final class GrokResults implements Consumer<GrokResult<?>> {
	private final Map<GrokResultKey<?>, Object> byKey =
		new LinkedHashMap<GrokResultKey<?>, Object>();
	
	public @Override void accept(GrokResult<?> result) {
		push(result);
	}
	
	public <V> void push(GrokResult<V> result) {
		if (byKey.containsKey(result.key)) {
			throw new IllegalStateException("duplicate grok result for " + result.key.uri());
		}
		byKey.put(result.key, result.value);
	}
	
	/**
	 * Typed fetch. The cast is sound because GrokResultKey#result
	 * enforced value/key agreement at construction; a failure here would
	 * mean the map was populated outside that path.
	 */
	@SuppressWarnings("unchecked")
	public <V> V value(GrokResultKey<V> key) {
		return (V) byKey.get(key);
	}
	
	public boolean has(GrokResultKey<?> key) { return byKey.containsKey(key); }
	public boolean isEmpty() { return byKey.isEmpty(); }
	public int size() { return byKey.size(); }
	
	/** Iteration view for renderers; values are the natural-typed objects. */
	public Map<GrokResultKey<?>, Object> asMap() {
		return java.util.Collections.unmodifiableMap(byKey);
	}
}
