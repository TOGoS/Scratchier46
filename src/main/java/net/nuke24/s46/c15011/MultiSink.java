package net.nuke24.s46.c15011;

import java.io.IOException;
import java.util.ArrayList;
import java.util.List;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * The core of the application: a sink of packets that fans each one
 * out to the backends.  The listener -> core hop and the core ->
 * backend hop speak the same protocol,
 * {@code ThrowingConsumer<Packet, IOException>}.
 *
 * <p>One receive thread per bound socket may call concurrently, so
 * dispatch is synchronized: backends need not be thread-safe, and
 * each backend sees whole packets one at a time.
 *
 * <p>If a backend throws, the remaining backends do not see that
 * packet; the failure propagates to the listener's caller, which
 * fails fast (closing every socket).
 */
public final class MultiSink implements ThrowingConsumer<Packet, IOException> {
	private final List<ThrowingConsumer<Packet, IOException>> sinks;
	
	public MultiSink(List<? extends ThrowingConsumer<Packet, IOException>> sinks) {
		// Copied so later mutation of the caller's list can't change us.
		this.sinks = new ArrayList<ThrowingConsumer<Packet, IOException>>(sinks);
	}
	
	public @Override synchronized void accept(Packet packet) throws IOException {
		for (ThrowingConsumer<Packet, IOException> sink : this.sinks) {
			sink.accept(packet);
		}
	}
}
