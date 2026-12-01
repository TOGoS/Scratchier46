package net.nuke24.s46.c15007.util;

import java.util.Map;

/**
 * Minimal JSON-lines emission: our records are flat string-to-string
 * dictionaries, so we need an encoder but not a parser or a dependency.
 */
public final class JsonLines {
	private JsonLines() {}
	
	/** One object (keys in map iteration order) with no trailing newline. */
	public static String encode(Map<String, String> fields) {
		StringBuilder sb = new StringBuilder();
		sb.append('{');
		boolean first = true;
		for (Map.Entry<String, String> field : fields.entrySet()) {
			if (!first) sb.append(',');
			first = false;
			encodeString(sb, field.getKey());
			sb.append(':');
			encodeString(sb, field.getValue());
		}
		sb.append('}');
		return sb.toString();
	}
	
	private static void encodeString(StringBuilder sb, String s) {
		sb.append('"');
		for (int i = 0; i < s.length(); i++) {
			char c = s.charAt(i);
			switch (c) {
				case '"':  sb.append("\\\"");  break;
				case '\\': sb.append("\\\\");  break;
				case '\b': sb.append("\\b");   break;
				case '\f': sb.append("\\f");   break;
				case '\n': sb.append("\\n");   break;
				case '\r': sb.append("\\r");   break;
				case '\t': sb.append("\\t");   break;
				default:
					if (c < 0x20 || c == 0x7F) {
						sb.append(String.format("\\u%04x", (int) c));
					} else {
						sb.append(c);
					}
			}
		}
		sb.append('"');
	}
}
