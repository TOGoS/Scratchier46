package net.nuke24.s46.c15007.sink;

import java.util.List;

/**
 * A {@link MultiSink} over byte chunks; the sink you usually want for
 * fan-out-extractors, since its constructors take {@link ByteSink}s
 * specifically -- children that carry the "don't store the ByteSequence"
 * contract's documented warning -- and it IS itself a ByteSink.
 *
 * <p>Fanning one chunk out to all children synchronously is safe under
 * buffer re-use precisely because each child reads the view during its
 * own accept() call, before the driver may touch it again.
 */
public final class MultiByteSink extends MultiSink<ByteSequence> implements ByteSink {
	@SafeVarargs
	public MultiByteSink(ByteSink... children) {
		super(children);
	}
	
	public MultiByteSink(List<? extends Sink<ByteSequence>> children) {
		// The super-ctor wants List<Sink<ByteSequence>>; copy to adjust types.
		super(new java.util.ArrayList<Sink<ByteSequence>>(children));
	}
}
