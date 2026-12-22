package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.SocketAddress;
import java.nio.charset.StandardCharsets;
import java.util.Arrays;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicReference;

import junit.framework.TestCase;

/**
 * Loopback-only round trip: never touches the external network, and
 * timeout-guarded so a regression fails fast instead of hanging.
 */
public class UDPListenerTest extends TestCase {
	private static final long WAIT_SECONDS = 5;
	
	public void testReceivesDatagramSentFromLoopback() throws Exception {
		final CountDownLatch received = new CountDownLatch(1);
		final AtomicReference<byte[]> payloadRef = new AtomicReference<byte[]>();
		final AtomicReference<SocketAddress> senderRef = new AtomicReference<SocketAddress>();
		
		DatagramSocket listenSocket = new DatagramSocket(
			new InetSocketAddress(InetAddress.getLoopbackAddress(), 0)
		);
		DatagramSocket sendSocket = new DatagramSocket();
		Thread listenerThread = new Thread(() -> {
			try {
				UDPListener.listen(listenSocket, packet -> {
					senderRef.set(packet.getSender());
					payloadRef.set(packet.getPayload());
					received.countDown();
				});
			} catch (IOException e) {
				// Expected once the test closes the socket to end the loop.
			}
		});
		listenerThread.start();
		try {
			byte[] message = "HELO from loopback".getBytes(StandardCharsets.UTF_8);
			sendSocket.send(new DatagramPacket(
				message,
				message.length,
				listenSocket.getLocalAddress(),
				listenSocket.getLocalPort()
			));
			
			assertTrue(
				"timed out waiting for a datagram",
				received.await(WAIT_SECONDS, TimeUnit.SECONDS)
			);
			assertTrue(Arrays.equals(message, payloadRef.get()));
			InetSocketAddress sender = (InetSocketAddress)senderRef.get();
			assertNotNull(sender);
			assertEquals(sendSocket.getLocalPort(), sender.getPort());
		} finally {
			listenSocket.close();
			sendSocket.close();
			listenerThread.join(TimeUnit.SECONDS.toMillis(WAIT_SECONDS));
		}
		assertFalse("listener thread should exit when the socket closes", listenerThread.isAlive());
	}
}
