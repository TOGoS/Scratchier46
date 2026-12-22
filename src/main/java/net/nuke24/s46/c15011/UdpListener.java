package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.net.SocketAddress;
import java.util.Arrays;

/**
 * Blocking receive loop: reads datagrams off a socket and hands each
 * one's payload to a {@link PacketBackend}.
 */
public final class UdpListener {
	/** UDP payloads top out below this; the buffer just needs to be big enough. */
	public static final int MAX_PAYLOAD_LENGTH = 65535;
	
	private UdpListener() {}
	
	public static void listen(DatagramSocket socket, PacketBackend backend) throws IOException {
		byte[] buffer = new byte[MAX_PAYLOAD_LENGTH];
		while (true) {
			DatagramPacket packet = new DatagramPacket(buffer, buffer.length);
			socket.receive(packet);
			// Fresh copy per datagram, so a backend may retain the payload.
			byte[] payload = Arrays.copyOfRange(
				packet.getData(),
				packet.getOffset(),
				packet.getOffset() + packet.getLength()
			);
			backend.onDatagram(packet.getSocketAddress(), payload);
		}
	}
}
