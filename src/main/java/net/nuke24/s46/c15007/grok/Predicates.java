package net.nuke24.s46.c15007.grok;

import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.Map;

/**
 * The static predicates this scanner's sinks emit, plus factories for
 * the dynamic families (pngText:*, id3v2:*).
 *
 * <p>Namespace rationale: per TSoft40's "Naming Things" guidance we use
 * a dated tag with colons as component separators --
 * {@code tag:nuke24.net,2026-12:s46:c15007:<predicate>}, the final
 * component being the dynamic one for open families (pngText:Author,
 * id3v2:TIT2). Tag URIs are location-free by design -- the same reason
 * bitprint earns URN treatment -- so these feel right even though
 * `|encoding` keeps them just URI-shaped rather than strict RFC-tag URIs.
 */
public final class Predicates {
	public static final String NS = "tag:nuke24.net,2026-12:s46:c15007:";
	
	// Digests: values are RAW digest bytes; renderers choose hex/base32/URN.
	public static final GrokResultKey<byte[]> BITPRINT_DIGEST =
		new GrokResultKey<byte[]>(NS + "bitprintDigest", byte[].class);        // 44: sha1 ++ tigertree
	public static final GrokResultKey<byte[]> SHA1_DIGEST =
		new GrokResultKey<byte[]>(NS + "sha1Digest", byte[].class);
	public static final GrokResultKey<byte[]> MD5_DIGEST =
		new GrokResultKey<byte[]>(NS + "md5Digest", byte[].class);
	public static final GrokResultKey<byte[]> GIT_OBJECT_DIGEST =
		new GrokResultKey<byte[]>(NS + "gitObjectDigest", byte[].class); // sha1 of "blob <len>\0"+content
	
	// Checksums: natural value is the number itself.
	public static final GrokResultKey<Long> CRC32 =
		new GrokResultKey<Long>(NS + "crc32", Long.class);               // unsigned value in low 32 bits
	public static final GrokResultKey<Integer> INET_CHECKSUM =
		new GrokResultKey<Integer>(NS + "inetChecksum", Integer.class); // 0..65535
	
	// Byte windows.
	public static final GrokResultKey<byte[]> FIRST_16_BYTES =
		new GrokResultKey<byte[]>(NS + "first16Bytes", byte[].class);
	public static final GrokResultKey<byte[]> LAST_16_BYTES =
		new GrokResultKey<byte[]>(NS + "last16Bytes", byte[].class);
	
	// Format identification (literal strings; no encoding annotation needed).
	public static final GrokResultKey<String> FORMAT_LINE =
		new GrokResultKey<String>(NS + "formatLine", String.class);
	public static final GrokResultKey<String> FORMAT_URI =
		new GrokResultKey<String>(NS + "formatUri", String.class);
	public static final GrokResultKey<String> SHEBANG =
		new GrokResultKey<String>(NS + "shebang", String.class);
	public static final GrokResultKey<String> PDF_VERSION =
		new GrokResultKey<String>(NS + "pdfVersion", String.class);
	
	// Images: format is a literal; dimensions ride as the unambiguous
	// "128px,128px" string (architect's call: width+height always travel
	// together, so they're one GrokResult, and a px-pair string needs no
	// encoding suffix).
	public static final GrokResultKey<String> IMAGE_FORMAT =
		new GrokResultKey<String>(NS + "imageFormat", String.class);
	public static final GrokResultKey<String> IMAGE_DIMENSIONS =
		new GrokResultKey<String>(NS + "imageDimensions", String.class);
	
	// Dynamic-family factories -------------------------------------------------
	
	public static GrokResultKey<String> pngText(String keyword) {
		return new GrokResultKey<String>(NS + "pngText:" + keyword, String.class);
	}
	
	public static GrokResultKey<String> id3v2Frame(String frameId) {
		return new GrokResultKey<String>(NS + "id3v2:" + frameId, String.class);
	}
	
	// Presentation aliases: friendly names some renderers fan canonical
	// predicates out to (documented in JsonRenderer's table).
	public static final GrokResultKey<String> PNG_COMMENT =
		new GrokResultKey<String>(NS + "pngComment", String.class);
	
	
	/** Friendly id3 aliases keyed by v2.2/2.3/2.4 frame id. */
	public static final Map<String, String> ID3_FRIENDLY;
	static {
		Map<String, String> m = new LinkedHashMap<String, String>();
		m.put("TT2", "title"); m.put("TIT2", "title");
		m.put("TP1", "artist"); m.put("TPE1", "artist");
		m.put("TAL", "album"); m.put("TALB", "album");
		m.put("TCO", "genre"); m.put("TCON", "genre");
		m.put("TRK", "track"); m.put("TRCK", "track");
		m.put("TYE", "year"); m.put("TYER", "year"); m.put("TDRC", "year");
		ID3_FRIENDLY = Collections.unmodifiableMap(m);
	}
	
	public static GrokResultKey<String> id3Friendly(String aliasName) {
		return new GrokResultKey<String>(NS + "id3:" + aliasName, String.class);
	}
	
	private Predicates() {}
}
