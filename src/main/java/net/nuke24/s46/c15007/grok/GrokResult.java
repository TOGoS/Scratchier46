package net.nuke24.s46.c15007.grok;

/**
 * One derived fact about a scanned stream: which predicate (see
 * {@link GrokResultKey}) the subject satisfies, and the value that
 * answers it in its natural representation.
 *
 * <p>Instances are immutable value records, built via
 * {@link GrokResultKey#result(Object)} so key/value type agreement is
 * enforced at construction.
 */
public final class GrokResult<V> {
	public final GrokResultKey<V> key;
	public final V value;
	
	GrokResult(GrokResultKey<V> key, V value) {
		this.key = key;
		this.value = value;
	}
	
	@Override
	public String toString() { return key + " = " + value; }
}
