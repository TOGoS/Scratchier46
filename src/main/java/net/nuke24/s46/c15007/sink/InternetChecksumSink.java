package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;

/**
 * The "internet checksum" of RFC 1071: the one's complement of the
 * one's complement sum of 16-bit big-endian words, trailing odd byte
 * zero-padded on the low side. Pushed as an Integer in [0, 65535];
 * hex rendering is the presentation layer's job.
 *
 * <p>Accumulation folds only at end-of-input (a long easily holds the
 * sum over any realistic stream: 2^47 at 4 GiB).
 */
public final class InternetChecksumSink implements ByteSink {
	private long sum = 0;
	private boolean oddBytePending = false; // chunk boundaries must not break word alignment
	private int oddByte = 0;
	private final Consumer<GrokResult<?>> results;
	
	public InternetChecksumSink(Consumer<GrokResult<?>> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent()) {
			long folded = sum + (oddBytePending ? (oddByte << 8) : 0); // RFC: pad odd tail with zero octet
			while ((folded >>> 16) != 0) {
				folded = (folded & 0xFFFF) + (folded >>> 16);
			}
			results.accept(Predicates.INET_CHECKSUM.result((int) (~folded & 0xFFFF)));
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
