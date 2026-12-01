package net.nuke24.s46.c15007;

import java.util.Arrays;
import java.util.List;
import java.util.Map;

import net.nuke24.s46.c15007.hash.BitprintScheme;
import net.nuke24.s46.c15007.hash.SHA1Scheme;
import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.Crc32Sink;
import net.nuke24.s46.c15007.sink.DigestSink;
import net.nuke24.s46.c15007.sink.FileContext;
import net.nuke24.s46.c15007.sink.FirstBytesSink;
import net.nuke24.s46.c15007.sink.FormatLineSink;
import net.nuke24.s46.c15007.sink.GitObjectSink;
import net.nuke24.s46.c15007.sink.Id3v2Sink;
import net.nuke24.s46.c15007.sink.ImageDimensionsSink;
import net.nuke24.s46.c15007.sink.InetChecksumSink;
import net.nuke24.s46.c15007.sink.LastBytesSink;
import net.nuke24.s46.c15007.sink.PngSink;

/**
 * The registry of extractors Main knows about. A factory builds one sink
 * instance per scanned file, wiring it to push its derived properties
 * into that file's shared results map when it sees end-of-input.
 *
 * <p>Order matters for output: results are emitted in the order sinks
 * finalize, and MultiSink forwards the end marker in registration order.
 */
public final class Extractors {
	public interface Factory {
		ByteSink create(Map<String, String> results, FileContext file);
	}
	
	public static final class Entry {
		public final String name;
		public final Factory factory;
		
		public Entry(String name, Factory factory) {
			this.name = name;
			this.factory = factory;
		}
	}
	
	// Bitprint first: it's the stream's primary identifier.
	// (CLI entry names stay short; output property keys carry encoding
	// suffixes -- see the architect's key-naming convention.)
	public static final List<Entry> ALL = Arrays.asList(
		new Entry("bitprint", (results, file) -> DigestSink.forScheme(BitprintScheme.instance, "bitprintUrn", results)),
		new Entry("sha1", (results, file) -> DigestSink.forScheme(SHA1Scheme.instance, "sha1Urn", results)),
		new Entry("md5", (results, file) -> DigestSink.hexOf("MD5", "md5Hex", results)),
		new Entry("gitobject", (results, file) -> new GitObjectSink(file, results)),
		new Entry("crc32", (results, file) -> new Crc32Sink(results)),
		new Entry("sfv", (results, file) -> Crc32Sink.sfv(results)),
		new Entry("inetChecksum", (results, file) -> new InetChecksumSink(results)),
		new Entry("first16", (results, file) -> new FirstBytesSink(16, "first16Hex", results)),
		new Entry("last16", (results, file) -> new LastBytesSink(16, "last16Hex", results)),
		new Entry("formatLine", (results, file) -> new FormatLineSink(results)),
		new Entry("png", (results, file) -> new PngSink(results)),
		new Entry("imageDimensions", (results, file) -> new ImageDimensionsSink(results)),
		new Entry("id3v2", (results, file) -> new Id3v2Sink(results))
	);
	
	private Extractors() {}
	
	/** Entries matching the given names (registry order); "all" = ALL. */
	public static List<Entry> select(List<String> names) {
		if (names.size() == 1 && names.get(0).equals("all")) return ALL;
		for (final String name : names) {
			boolean known = false;
			for (Entry entry : ALL) {
				if (entry.name.equals(name)) { known = true; break; }
			}
			if (!known) {
				throw new IllegalArgumentException("unknown extractor '" + name + "'; known: " + names());
			}
		}
		return ALL.stream()
			.filter(entry -> names.contains(entry.name))
			.collect(java.util.stream.Collectors.toList());
	}
	
	public static String names() {
		StringBuilder sb = new StringBuilder();
		for (Entry entry : ALL) {
			if (sb.length() > 0) sb.append(", ");
			sb.append(entry.name);
		}
		return sb.toString();
	}
}
