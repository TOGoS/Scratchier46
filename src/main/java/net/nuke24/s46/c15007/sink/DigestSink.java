package net.nuke24.s46.c15007.sink;

import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.Map;
import java.util.Optional;
import java.util.function.Function;

import net.nuke24.s46.c15007.hash.HashURIScheme;
import net.nuke24.s46.c15007.util.Hex;

/**
 * The MessageDigest wrapper: a {@link ByteSink} that eagerly folds each
 * chunk into a digest (so it never retains the re-used buffer, per the
 * ByteSink contract) and, on end-of-input, renders the digest and pushes
 * the result into the file's shared results map under a given key.
 *
 * <p>Rendering is pluggable: hex for MD5-family digests, URI form for
 * schemes like bitprint (see {@link HashURIScheme}).
 */
public final class DigestSink implements ByteSink {
	private final MessageDigest digest;
	private final Function<byte[], String> renderer;
	private final String resultKey;
	private final Map<String, String> results;
	
	public DigestSink(
		MessageDigest digest,
		Function<byte[], String> renderer,
		String resultKey,
		Map<String, String> results
	) {
		this.digest = digest;
		this.renderer = renderer;
		this.resultKey = resultKey;
		this.results = results;
	}
	
	/** Digests via the scheme's own MessageDigest; renders its URI. */
	public static DigestSink forScheme(HashURIScheme scheme, String resultKey, Map<String, String> results) {
		return new DigestSink(scheme.newDigest(), scheme::hashToUri, resultKey, results);
	}
	
	/** Plain MessageDigest by JCA name; renders lowercase hex. */
	public static DigestSink hexOf(String algorithm, String resultKey, Map<String, String> results) {
		MessageDigest digest;
		try {
			digest = MessageDigest.getInstance(algorithm);
		} catch (NoSuchAlgorithmException e) {
			throw new IllegalArgumentException("No such message digest algorithm: " + algorithm, e);
		}
		return new DigestSink(digest, Hex::encode, resultKey, results);
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			ByteSequence chunk = item.get();
			digest.update(chunk.array(), chunk.offset(), chunk.length());
			// Note we must NOT keep `chunk` or its array: the driver re-uses them.
		} else {
			results.put(resultKey, renderer.apply(digest.digest()));
		}
	}
}
