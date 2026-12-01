package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.grok.ScanContext;

/**
 * The hash Git assigns a blob: SHA-1 over "blob &lt;len&gt;\0" followed by
 * the content. Pushed as the raw 20 digest bytes; the presentation
 * layer renders the {@code x-git-object:<hex>} URI per
 * nuke24.net/docs/2014/GitObjectURIScheme.html.
 *
 * <p>Single-pass-ness has a price: the header embeds the content
 * length, so this sink requires a size known up front via
 * {@link ScanContext}. Unknown size (negative) reports nothing, and a
 * byte count that disagrees with the declared size (file shrank
 * mid-scan) reports nothing rather than a wrong hash.
 */
public final class GitObjectSink implements ByteSink {
	private final MessageDigest sha1;
	private final long declaredSize;
	private long bytesFed = 0;
	private final Consumer<GrokResult<?>> results;
	
	public GitObjectSink(ScanContext context, Consumer<GrokResult<?>> results) {
		this.results = results;
		this.declaredSize = context.size();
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
			results.accept(Predicates.GIT_OBJECT_DIGEST.result(sha1.digest()));
		}
	}
}
