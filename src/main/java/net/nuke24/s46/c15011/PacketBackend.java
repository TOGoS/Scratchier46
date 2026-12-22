package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.SocketAddress;

/**
 * Something that does something with received UDP datagrams.
 * Implement, register a factory in {@link Backends}, and it becomes
 * selectable via the CLI's {@code --backend=name} flag.
 */
public interface PacketBackend {
	/**
	 * Handle one datagram. {@code payload} is a fresh copy owned by
	 * the caller, so implementations may retain it.
	 */
	void onDatagram(SocketAddress sender, byte[] payload) throws IOException;
}
