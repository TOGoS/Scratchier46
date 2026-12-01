package net.nuke24.s46.c15007.sink;

import java.util.Map;
import java.util.Optional;
import java.util.function.Function;
import java.util.zip.CRC32;

/**
 * CRC-32 (the IEEE 802.3 / zip / PNG variant) with pluggable text
 * rendering under a chosen result key. Two renderings matter in
 * practice:
 *
 * <ul>
 *   <li>{@code crc32Hex}: 8 lowercase hex digits -- which is what
 *       classic .sfv files (QuickSFV etc.) record verbatim.</li>
 *   <li>{@code sfv}: signed 32-bit decimal -- the variant some SFV
 *       writers emit; useful when diffing against odd .sfv files
 *       found in the wild.</li>
 * </ul>
 *
 * <p>Both are the same underlying value; the second entry is about
 * representation, not a different checksum.
 */
public final class Crc32Sink implements ByteSink {
	private final CRC32 crc = new CRC32();
	private final String resultKey;
	private final Function<Long, String> renderer;
	private final Map<String, String> results;
	
	public Crc32Sink(Map<String, String> results) {
		this("crc32Hex", new Function<Long, String>() {
			public String apply(Long v) { return String.format("%08x", v); }
		}, results);
	}
	
	public Crc32Sink(String resultKey, Function<Long, String> renderer, Map<String, String> results) {
		this.resultKey = resultKey;
		this.renderer = renderer;
		this.results = results;
	}
	
	/** Key "crc32Hex", lowercase hex. */
	public static Crc32Sink crc32Hex(Map<String, String> results) {
		return new Crc32Sink(results);
	}
	
	/** Key "sfv": the same value rendered as signed decimal (SFV quirk). */
	public static Crc32Sink sfv(Map<String, String> results) {
		return new Crc32Sink("sfv", new Function<Long, String>() {
			public String apply(Long v) { return String.valueOf(v.intValue()); }
		}, results);
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			ByteSequence chunk = item.get();
			crc.update(chunk.array(), chunk.offset(), chunk.length());
		} else {
			results.put(resultKey, renderer.apply(crc.getValue()));
		}
	}
}
