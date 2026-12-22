package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.util.Arrays;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * Blocking receive loop: reads datagrams off a socket and pushes
 * each one, as a {@link Packet}, into the given core sink -- the
 * same protocol the core uses toward its backends.
 */
public final class UDPListener {
	/** UDP payloads top out below this; the buffer just needs to be big enough. */
	public static final int MAX_PAYLOAD_LENGTH = 65535;
	
	private UDPListener() {}
	
	public static void listen(
		DatagramSocket socket,
		ThrowingConsumer<Packet, IOException> core
	) throws IOException {
		byte[] buffer = new byte[MAX_PAYLOAD_LENGTH];
		while (true) {
			DatagramPacket datagram = new DatagramPacket(buffer, buffer.length);
			socket.receive(datagram);
			// Fresh copy per datagram, so the packet may outlive the receive buffer.
			byte[] payload = Arrays.copyOfRange(
				datagram.getData(),
				datagram.getOffset(),
				datagram.getOffset() + datagram.getLength()
			);
			core.accept(new Packet(datagram.getSocketAddress(), payload));
		}
	}
}
