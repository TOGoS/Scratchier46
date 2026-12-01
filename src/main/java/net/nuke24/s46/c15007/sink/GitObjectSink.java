package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.Map;
import java.util.Optional;

import net.nuke24.s46.c15007.util.Hex;

/**
 * The hash Git assigns a blob: SHA-1 over "blob &lt;len&gt;\0" followed by the
 * content, reported as {@code x-git-object:<hex>} per
 * nuke24.net/docs/2014/GitObjectURIScheme.html.
 *
 * <p>Single-pass-ness has a price here: the header embeds the content
 * length, which an unknown-length stream doesn't know up front. So this
 * sink requires a pre-stat'ed size via {@link FileContext}; if the size
 * is unknown (negative) nothing is reported, and if the actual byte
 * count disagrees with the stat (file shrank mid-scan, say) nothing is
 * reported rather than a wrong hash.
 */
public final class GitObjectSink implements ByteSink {
	public static final String SCHEME_PREFIX = "x-git-object:";
	
	private final MessageDigest sha1;
	private final long declaredSize;
	private long bytesFed = 0;
	private final Map<String, String> results;
	
	public GitObjectSink(FileContext file, Map<String, String> results) {
		this.results = results;
		this.declaredSize = file.size();
		MessageDigest digest = null;
		if (declaredSize >= 0) {
			try {
				digest = MessageDigest.getInstance("SHA-1");
			} catch (NoSuchAlgorithmException impossible) {
				throw new AssertionError(impossible);
			}
			digest.update(("blob " + declaredSize + "\0").getBytes(StandardCharsets.US_ASCII));
		}
		this.sha1 = digest;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			if (sha1 == null) return;
			ByteSequence chunk = item.get();
			sha1.update(chunk.array(), chunk.offset(), chunk.length());
			bytesFed += chunk.length();
		} else if (sha1 != null && bytesFed == declaredSize) {
			results.put("gitObjectUri", SCHEME_PREFIX + Hex.encode(sha1.digest()));
		}
	}
}
