package net.nuke24.s46.c15007;

import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;

import net.nuke24.s46.c15007.grok.GrokResultKey;
import net.nuke24.s46.c15007.grok.Grokker;
import net.nuke24.s46.c15007.grok.Grokkers;
import net.nuke24.s46.c15007.grok.Predicates;
import net.nuke24.s46.c15007.hash.BitprintDigest;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.Crc32Sink;
import net.nuke24.s46.c15007.sink.DigestSink;
import net.nuke24.s46.c15007.sink.FirstBytesSink;
import net.nuke24.s46.c15007.sink.FormatLineSink;
import net.nuke24.s46.c15007.sink.GitObjectSink;
import net.nuke24.s46.c15007.sink.Id3v2Sink;
import net.nuke24.s46.c15007.sink.ImageDimensionsSink;
import net.nuke24.s46.c15007.sink.InetChecksumSink;
import net.nuke24.s46.c15007.sink.LastBytesSink;
import net.nuke24.s46.c15007.sink.PngSink;

/**
 * The registry of named grokkers the CLI selects between. Names here
 * are CLI ergonomics only -- output is keyed by predicate URI (see
 * {@code JsonRenderer}); e.g. selecting "crc32" yields a single typed
 * result that the renderer spells as both crc32|hex and
 * crc32|signedDecimal.
 *
 * <p>Entry order is presentation order for the dynamic families; the
 * canonical predicate order lives in the renderer's table.
 */
public final class Extractors {
	
	public static final class Named {
		public final String name;
		public final Grokker grokker;
		
		public Named(String name, Grokker grokker) {
			this.name = name;
			this.grokker = grokker;
		}
	}
	
	/** DigestSink factory helper: MessageDigest.byName with a loud wrapper. */
	private static Grokker digest(String algorithm, GrokResultKey<byte[]> key) {
		return (context, results) -> {
			MessageDigest md;
			try {
				md = MessageDigest.getInstance(algorithm);
			} catch (NoSuchAlgorithmException e) {
				throw new IllegalArgumentException("No such message digest algorithm: " + algorithm, e);
			}
			return new DigestSink(md, key, results);
		};
	}
	
	// Bitprint first: it's the stream's primary identifier.
	public static final List<Named> ALL = Arrays.asList(
		new Named("bitprint", (context, results) -> new DigestSink(new BitprintDigest(), Predicates.BITPRINT, results)),
		new Named("sha1", digest("SHA-1", Predicates.SHA1_DIGEST)),
		new Named("md5", digest("MD5", Predicates.MD5_DIGEST)),
		new Named("gitobject", GitObjectSink::new),
		new Named("crc32", (context, results) -> new Crc32Sink(results)),
		new Named("inetChecksum", (context, results) -> new InetChecksumSink(results)),
		new Named("first16", (context, results) -> new FirstBytesSink(16, Predicates.FIRST_16_BYTES, results)),
		new Named("last16", (context, results) -> new LastBytesSink(16, Predicates.LAST_16_BYTES, results)),
		new Named("formatLine", (context, results) -> new FormatLineSink(results)),
		new Named("png", (context, results) -> new PngSink(results)),
		new Named("imageDimensions", (context, results) -> new ImageDimensionsSink(results)),
		new Named("id3v2", (context, results) -> new Id3v2Sink(results))
	);
	
	private Extractors() {}
	
	/**
	 * Grokker bundle for the given names, in request order, deduped
	 * (re-selecting a grokker would only trip the bag's duplicate
	 * predicate throw); the single name "all" means everything.
	 */
	public static Grokker select(List<String> names) {
		List<String> wanted = new ArrayList<String>();
		if (names.size() == 1 && names.get(0).equals("all")) {
			for (Named entry : ALL) wanted.add(entry.name);
		} else {
			for (String name : names) {
				if (wanted.contains(name)) continue; // dedupe
				wanted.add(name);
			}
		}
		List<Grokker> chosen = new ArrayList<Grokker>();
		for (String name : wanted) {
			boolean known = false;
			for (Named entry : ALL) {
				if (entry.name.equals(name)) {
					chosen.add(entry.grokker);
					known = true;
					break;
				}
			}
			if (!known) {
				throw new IllegalArgumentException("unknown extractor '" + name + "'; known: " + names());
			}
		}
		return Grokkers.all(chosen);
	}
	
	public static String names() {
		StringBuilder sb = new StringBuilder();
		for (Named entry : ALL) {
			if (sb.length() > 0) sb.append(", ");
			sb.append(entry.name);
		}
		return sb.toString();
	}
}
