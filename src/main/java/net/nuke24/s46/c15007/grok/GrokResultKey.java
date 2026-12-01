package net.nuke24.s46.c15007.grok;

import java.util.Objects;

/**
 * Identifies WHAT a grok result says about its subject: a predicate URI.
 * "What's the X of the thing" -- X is the key; the GrokResult's value
 * field carries the thing itself, in its most natural Java type (raw
 * digest bytes, a number, a string literal).
 *
 * <p>Static predicates are URIs in our own tag space (see
 * {@link Predicates}); sinks may also mint dynamic ones for
 * open-ended families, e.g. {@code ...pngText:Author}, {@code ...id3v2:TIT2}.
 *
 * <p>Encoding notation: when a value's natural representation isn't a
 * self-describing literal, presentations annotate the key with the URI-
 * like form {@code <predicate>|<encoding>} -- e.g.
 * {@code ...sha1Digest|hex} or {@code ...crc32|signedDecimal} -- rather
 * than glomming arbitrary suffixes onto the name. The {@code |encoding}
 * part is a PRESENTATION concern (see JsonRenderer): sinks push bare
 * predicates and typed values; one predicate may fan out to several
 * encoded output keys (crc32 -> both hex and signed decimal, matching
 * the two spellings real .sfv files use).
 */
public final class GrokResultKey<V> {
	private final String uri;
	private final Class<V> valueType;
	
	public GrokResultKey(String uri, Class<V> valueType) {
		this.uri = uri;
		this.valueType = valueType;
	}
	
	public String uri() { return uri; }
	public Class<V> valueType() { return valueType; }
	
	/** The URI-like {@code <predicate>|<encoding>} presentation key. */
	public String withEncoding(String encoding) { return uri + "|" + encoding; }
	
	/**
	 * Type-checked value factory: a GrokResult can only be built with a
	 * value matching this key's declared type (throwing loudly on mismatch,
	 * by architect decree -- a key/value disagreement is a bug, not data).
	 */
	public GrokResult<V> result(V value) {
		if (value != null && !valueType.isInstance(value)) {
			throw new IllegalArgumentException("Result for " + uri + " must be a "
				+ valueType.getSimpleName() + ", got " + value.getClass().getName());
		}
		return new GrokResult<V>(this, value);
	}
	
	@Override
	public boolean equals(Object other) {
		if (!(other instanceof GrokResultKey)) return false;
		return uri.equals(((GrokResultKey<?>) other).uri);
	}
	
	@Override
	public int hashCode() { return Objects.hashCode(uri); }
	
	@Override
	public String toString() { return uri; }
}
