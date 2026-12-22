package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.DatagramPacket;
import java.net.DatagramSocket;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Collections;
import java.util.List;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.TimeUnit;

import junit.framework.TestCase;

/**
 * Loopback-only round trips: never touches the external network,
 * and timeout-guarded so a regression fails fast instead of hanging.
 */
public class UDPListenerTest extends TestCase {
	private static final long WAIT_SECONDS = 5;
	
	private static byte[] utf8(String text) {
		return text.getBytes(StandardCharsets.UTF_8);
	}
	
	private static void send(DatagramSocket sendSocket, byte[] message, DatagramSocket target)
	throws IOException {
		sendSocket.send(new DatagramPacket(
			message,
			message.length,
			target.getLocalAddress(),
			target.getLocalPort()
		));
	}
	
	public void testReceivesDatagramSentFromLoopback() throws Exception {
		final CountDownLatch received = new CountDownLatch(1);
		final List<Packet> packets = Collections.synchronizedList(new ArrayList<Packet>());
		
		DatagramSocket listenSocket = new DatagramSocket(
			new InetSocketAddress(InetAddress.getLoopbackAddress(), 0)
		);
		DatagramSocket sendSocket = new DatagramSocket();
		Thread listenerThread = new Thread(() -> {
			try {
				UDPListener.listen(Collections.singletonList(listenSocket), packet -> {
					packets.add(packet);
					received.countDown();
				});
			} catch (IOException e) {
				// Expected once the test closes the socket to end the loop.
			}
		});
		listenerThread.start();
		try {
			send(sendSocket, utf8("HELO from loopback"), listenSocket);
			
			assertTrue(
				"timed out waiting for a datagram",
				received.await(WAIT_SECONDS, TimeUnit.SECONDS)
			);
			assertEquals(1, packets.size());
			assertTrue(Arrays.equals(utf8("HELO from loopback"), packets.get(0).getPayload()));
			InetSocketAddress sender = (InetSocketAddress)packets.get(0).getSender();
			assertNotNull(sender);
			assertEquals(sendSocket.getLocalPort(), sender.getPort());
		} finally {
			listenSocket.close();
			sendSocket.close();
			listenerThread.join(TimeUnit.SECONDS.toMillis(WAIT_SECONDS));
		}
		assertFalse("listener thread should exit when the socket closes", listenerThread.isAlive());
	}
	
	public void testEverySocketFeedsTheSameCore() throws Exception {
		final CountDownLatch received = new CountDownLatch(2);
		final List<String> texts = Collections.synchronizedList(new ArrayList<String>());
		
		DatagramSocket socketA = new DatagramSocket(
			new InetSocketAddress(InetAddress.getLoopbackAddress(), 0)
		);
		DatagramSocket socketB = new DatagramSocket(
			new InetSocketAddress(InetAddress.getLoopbackAddress(), 0)
		);
		DatagramSocket sendSocket = new DatagramSocket();
		Thread listenerThread = new Thread(() -> {
			try {
				UDPListener.listen(Arrays.asList(socketA, socketB), packet -> {
					texts.add(new String(packet.getPayload(), StandardCharsets.UTF_8));
					received.countDown();
				});
			} catch (IOException e) {
				// Expected once the test closes the sockets to end the loops.
			}
		});
		listenerThread.start();
		try {
			send(sendSocket, utf8("alpha"), socketA);
			send(sendSocket, utf8("beta"), socketB);
			
			assertTrue(
				"timed out waiting for datagrams from both sockets",
				received.await(WAIT_SECONDS, TimeUnit.SECONDS)
			);
			// Arrival order across sockets is not guaranteed.
			assertTrue(texts.contains("alpha"));
			assertTrue(texts.contains("beta"));
		} finally {
			socketA.close();
			socketB.close();
			sendSocket.close();
			listenerThread.join(TimeUnit.SECONDS.toMillis(WAIT_SECONDS));
		}
		assertFalse("listener thread should exit when the sockets close", listenerThread.isAlive());
	}
}
