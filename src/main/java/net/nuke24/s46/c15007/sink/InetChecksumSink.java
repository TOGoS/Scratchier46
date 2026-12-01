package net.nuke24.s46.c15007.sink;

import java.util.Map;
import java.util.Optional;

/**
 * The "internet checksum" of RFC 1071: the one's complement of the one's
 * complement sum of 16-bit big-endian words, with a trailing odd byte
 * zero-padded on the low side. Reported as 4 lowercase hex digits.
 *
 * <p>Accumulation happens without intermediate folding (a long easily
 * holds the sum over any realistic stream: 2^47 at 4 GiB), folding only
 * at end-of-input.
 */
public final class InetChecksumSink implements ByteSink {
	private long sum = 0;
	private boolean oddBytePending = false; // chunk boundaries must not break word alignment
	private int oddByte = 0;
	private final Map<String, String> results;
	
	public InetChecksumSink(Map<String, String> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent()) {
			long folded = sum + (oddBytePending ? (oddByte << 8) : 0); // RFC: pad odd tail with zero octet
			while ((folded >>> 16) != 0) {
				folded = (folded & 0xFFFF) + (folded >>> 16);
			}
			results.put("inetChecksumHex", String.format("%04x", (~folded) & 0xFFFF));
			return;
		}
		ByteSequence chunk = item.get();
		byte[] a = chunk.array();
		int off = chunk.offset();
		int end = off + chunk.length();
		int i = off;
		if (oddBytePending && i < end) {
			sum += (oddByte << 8) | (a[i] & 0xFF);
			i++;
			oddBytePending = false;
		}
		for (; i + 1 < end; i += 2) {
			sum += (a[i] & 0xFF) << 8 | (a[i + 1] & 0xFF);
		}
		if (i < end) {
			oddByte = a[i] & 0xFF;
			oddBytePending = true;
		}
	}
}
