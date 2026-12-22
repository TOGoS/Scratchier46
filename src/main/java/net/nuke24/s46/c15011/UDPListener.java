package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.concurrent.atomic.AtomicReference;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * Receive loops: one thread per bound socket, each pushing datagrams
 * as {@link Packet}s into the same core sink -- the protocol the
 * core uses toward its backends.
 *
 * <p>The threads run until their sockets close (closing a socket
 * unblocks its receive, which is how the loop is stopped).  A
 * failure in any receiver closes every socket, so the caller gets
 * the first failure once all threads have drained.
 */
public final class UDPListener {
	/** UDP payloads top out below this; the buffer just needs to be big enough. */
	public static final int MAX_PAYLOAD_LENGTH = 65535;
	
	private UDPListener() {}
	
	private static void receiveDatagrams(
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
	
	public static void listen(
		List<DatagramSocket> sockets,
		ThrowingConsumer<Packet, IOException> core
	) throws IOException {
		final AtomicReference<Exception> firstFailure = new AtomicReference<Exception>();
		List<Thread> receivers = new ArrayList<Thread>(sockets.size());
		for (final DatagramSocket socket : sockets) {
			Thread receiver = new Thread(() -> {
				try {
					receiveDatagrams(socket, core);
				} catch (IOException e) {
					// A closed socket is the expected way to stop this loop.
					if (socket.isClosed()) return;
					firstFailure.compareAndSet(null, e);
					closeAll(sockets);
				} catch (RuntimeException e) {
					firstFailure.compareAndSet(null, e);
					closeAll(sockets);
				}
			});
			receiver.start();
			receivers.add(receiver);
		}
		for (Thread receiver : receivers) {
			try {
				receiver.join();
			} catch (InterruptedException e) {
				Thread.currentThread().interrupt();
				closeAll(sockets);
			}
		}
		Exception failure = firstFailure.get();
		if (failure instanceof IOException) throw (IOException)failure;
		if (failure != null) throw (RuntimeException)failure;
	}
	
	private static void closeAll(List<DatagramSocket> sockets) {
		for (DatagramSocket socket : sockets) {
			socket.close();
		}
	}
}
