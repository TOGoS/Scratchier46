package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;
import java.util.zip.CRC32;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;

/**
 * CRC-32 (IEEE 802.3 / zip / PNG / SFV variant). The value pushed is
 * the unsigned number boxed as a Long (natural representation); the
 * presentation layer emits both the hex face and the signed-decimal
 * "sfv" face that some .sfv writers use.
 */
public final class Crc32Sink implements ByteSink {
	private final CRC32 crc = new CRC32();
	private final Consumer<GrokResult<?>> results;
	
	public Crc32Sink(Consumer<GrokResult<?>> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			ByteSequence chunk = item.get();
			crc.update(chunk.array(), chunk.offset(), chunk.length());
		} else {
			results.accept(Predicates.CRC32.result(crc.getValue()));
		}
	}
}
