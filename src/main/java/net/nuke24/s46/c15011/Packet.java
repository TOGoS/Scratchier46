package net.nuke24.s46.c15011;

import java.net.SocketAddress;

/**
 * One received UDP datagram: who sent it and what it carried.
 *
 * <p>The payload is a fresh copy that travels with the packet --
 * it never aliases the socket's receive buffer -- so sinks may
 * retain it beyond the call.  Treat the bytes as read-only;
 * they are shared with every downstream sink the packet visits.
 */
public final class Packet {
	private final SocketAddress sender;
	private final byte[] payload;
	
	public Packet(SocketAddress sender, byte[] payload) {
		this.sender = sender;
		this.payload = payload;
	}
	
	public SocketAddress getSender() { return this.sender; }
	public byte[] getPayload() { return this.payload; }
}
