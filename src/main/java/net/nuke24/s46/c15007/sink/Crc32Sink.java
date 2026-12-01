package net.nuke24.s46.c15007.sink;

import java.util.Map;
import java.util.Optional;
import java.util.zip.CRC32;

/** CRC-32 (the IEEE 802.3 / zip variant), rendered as 8 lowercase hex digits. */
public final class Crc32Sink implements ByteSink {
	private final CRC32 crc = new CRC32();
	private final Map<String, String> results;
	
	public Crc32Sink(Map<String, String> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			ByteSequence chunk = item.get();
			crc.update(chunk.array(), chunk.offset(), chunk.length());
		} else {
			results.put("crc32", String.format("%08x", crc.getValue()));
		}
	}
}
