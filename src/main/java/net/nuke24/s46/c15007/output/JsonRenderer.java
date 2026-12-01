package net.nuke24.s46.c15007.output;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import net.nuke24.s46.c15007.grok.GrokResultKey;
import net.nuke24.s46.c15007.grok.GrokResults;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.hash.BitprintScheme;
import net.nuke24.s46.c15007.hash.SHA1Scheme;
import net.nuke24.s46.c15007.util.Hex;

/**
 * Turns a bag of typed {@link GrokResults} into flat string-to-string
 * JSON fields. This is the layer that owns output *names*: each entry
 * spells its key as {@code <predicate URI>} plus an {@code |encoding}
 * annotation where the value's natural type needs one to be textual
 * (hex of raw digest bytes, say), and a predicate may fan out to
 * several encodings at once -- crc32 becomes both {@code |hex} and
 * {@code |signedDecimal}, the latter being the flavor of .sfv file
 * QuickSFV readers also accept.
 *
 * <p>Type strictness per the architect: a byte[] encoder handed a Map
 * throws loudly. Unknown predicates with String values render as
 * literals under their own URI (self-describing names are the point of
 * predicate URIs); unknown predicates with non-String values throw --
 * silently guessing an encoding is how you get a manifest full of lies.
 *
 * <p>Order: canonical predicates first (table order below), then
 * dynamic-family results (pngText.*, id3v2.*) in the order they landed.
 */
public final class JsonRenderer {
	
	private interface Encoder {
		String encode(Object value);
	}
	
	private static final class Rule {
		final GrokResultKey<?> key;
		final String encoding; // null => literal, no |suffix
		final Encoder encoder;
		
		Rule(GrokResultKey<?> key, String encoding, Encoder encoder) {
			this.key = key;
			this.encoding = encoding;
			this.encoder = encoder;
		}
		
		String outputName() {
			return encoding == null ? key.uri() : key.withEncoding(encoding);
		}
	}
	
	private static byte[] bytes(Object v, GrokResultKey<?> key) {
		if (!(v instanceof byte[])) throw mismatch(key, byte[].class, v);
		return (byte[]) v;
	}
	
	private static long unsigned(Object v, GrokResultKey<?> key) {
		if (!(v instanceof Long)) throw mismatch(key, Long.class, v);
		return (Long) v;
	}
	
	private static int integer(Object v, GrokResultKey<?> key) {
		if (!(v instanceof Integer)) throw mismatch(key, Integer.class, v);
		return (Integer) v;
	}
	
	private static String literal(Object v, GrokResultKey<?> key) {
		if (!(v instanceof String)) throw mismatch(key, String.class, v);
		return (String) v;
	}
	
	private static IllegalArgumentException mismatch(GrokResultKey<?> key, Class<?> want, Object got) {
		return new IllegalArgumentException("Renderer expected " + want.getSimpleName()
			+ " for " + key.uri() + " but got " + (got == null ? "null" : got.getClass().getName()));
	}
	
	private static final Encoder HEX_BYTES = v -> Hex.encode((byte[]) v);
	
	// Canonical table: order defines output order.
	private static final List<Rule> RULES = Arrays.asList(
		new Rule(Predicates.BITPRINT, "urn", v -> BitprintScheme.instance.hashToUri(bytes(v, Predicates.BITPRINT))),
		new Rule(Predicates.SHA1_DIGEST, "urn", v -> SHA1Scheme.instance.hashToUri(bytes(v, Predicates.SHA1_DIGEST))),
		new Rule(Predicates.MD5_DIGEST, "hex", v -> Hex.encode(bytes(v, Predicates.MD5_DIGEST))),
		new Rule(Predicates.GIT_OBJECT_DIGEST, "x-git-object",
			v -> "x-git-object:" + Hex.encode(bytes(v, Predicates.GIT_OBJECT_DIGEST))),
		new Rule(Predicates.CRC32, "hex", v -> String.format("%08x", unsigned(v, Predicates.CRC32))),
		new Rule(Predicates.CRC32, "signedDecimal",
			v -> String.valueOf((int) unsigned(v, Predicates.CRC32))), // the .sfv variant spelling
		new Rule(Predicates.INET_CHECKSUM, "hex", v -> String.format("%04x", integer(v, Predicates.INET_CHECKSUM))),
		new Rule(Predicates.FIRST_16_BYTES, "hex", v -> Hex.encode(bytes(v, Predicates.FIRST_16_BYTES))),
		new Rule(Predicates.LAST_16_BYTES, "hex", v -> Hex.encode(bytes(v, Predicates.LAST_16_BYTES))),
		new Rule(Predicates.FORMAT_LINE, null, v -> literal(v, Predicates.FORMAT_LINE)),
		new Rule(Predicates.FORMAT_URI, null, v -> literal(v, Predicates.FORMAT_URI)),
		new Rule(Predicates.SHEBANG, null, v -> literal(v, Predicates.SHEBANG)),
		new Rule(Predicates.PDF_VERSION, null, v -> literal(v, Predicates.PDF_VERSION)),
		new Rule(Predicates.IMAGE_FORMAT, null, v -> literal(v, Predicates.IMAGE_FORMAT)),
		new Rule(Predicates.IMAGE_DIMENSIONS, null, v -> literal(v, Predicates.IMAGE_DIMENSIONS))
	);
	
	private JsonRenderer() {}
	
	/** Rendered fields, ordered; does not include sourceUri (caller's concern). */
	public static Map<String, String> render(GrokResults results) {
		Map<String, String> out = new LinkedHashMap<String, String>();
		Map<GrokResultKey<?>, Object> bag = results.asMap();
		
		for (Rule rule : RULES) {
			if (!bag.containsKey(rule.key)) continue;
			out.put(rule.outputName(), rule.encoder.encode(bag.get(rule.key)));
		}
		
		// Dynamic families + aliases, in the order they landed.
		List<Map.Entry<GrokResultKey<?>, Object>> entries =
			new ArrayList<Map.Entry<GrokResultKey<?>, Object>>(bag.entrySet());
		for (Map.Entry<GrokResultKey<?>, Object> entry : entries) {
			GrokResultKey<?> key = entry.getKey();
			if (containsRule(RULES, key)) continue; // canonicals already emitted
			String uri = key.uri();
			if (uri.startsWith(Predicates.NS + "pngText.")) {
				out.put(uri, literal(entry.getValue(), key));
				if (uri.equals(Predicates.NS + "pngText.Comment")) {
					out.put(Predicates.PNG_COMMENT.uri(), literal(entry.getValue(), key)); // alias fan-out
				}
			} else if (uri.startsWith(Predicates.NS + "id3v2.")) {
				out.put(uri, literal(entry.getValue(), key));
				String frameId = uri.substring((Predicates.NS + "id3v2.").length());
				String friendly = Predicates.ID3_FRIENDLY.get(frameId);
				if (friendly != null) {
					out.put(Predicates.id3Friendly(friendly).uri(), literal(entry.getValue(), key));
				}
			} else if (entry.getValue() instanceof String) {
				out.put(uri, (String) entry.getValue()); // unknown-but-literal: name is self-describing
			} else {
				throw new IllegalArgumentException("No presentation rule for " + uri
					+ " carrying " + entry.getValue().getClass().getName());
			}
		}
		return out;
	}
	
	private static boolean containsRule(List<Rule> rules, GrokResultKey<?> key) {
		for (Rule r : rules) {
			if (r.key.equals(key)) return true;
		}
		return false;
	}
}
