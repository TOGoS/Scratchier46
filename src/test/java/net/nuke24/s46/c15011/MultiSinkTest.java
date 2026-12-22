package net.nuke24.s46.c15011;

import java.io.IOException;
import java.net.InetSocketAddress;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;

import junit.framework.TestCase;
import net.nuke24.tscript34.p0010.ThrowingConsumer;

/** Fan-out core: every sink sees every packet, in order, same instance. */
public class MultiSinkTest extends TestCase {
	public void testEverySinkReceivesTheSamePacket() throws Exception {
		List<Packet> first = new ArrayList<Packet>();
		List<Packet> second = new ArrayList<Packet>();
		ThrowingConsumer<Packet, IOException> firstSink = p -> first.add(p);
		ThrowingConsumer<Packet, IOException> secondSink = p -> second.add(p);
		Packet packet = new Packet(
			new InetSocketAddress("192.0.2.1", 47000),
			new byte[] { 1, 2, 3 }
		);
		
		new MultiSink(Arrays.asList(firstSink, secondSink)).accept(packet);
		
		assertEquals(1, first.size());
		assertEquals(1, second.size());
		assertSame(packet, first.get(0));
		assertSame(packet, second.get(0));
	}
	
	public void testFailingSinkStopsTheFanOut() {
		List<Packet> reached = new ArrayList<Packet>();
		ThrowingConsumer<Packet, IOException> failing = p -> {
			throw new IOException("boom");
		};
		ThrowingConsumer<Packet, IOException> after = p -> reached.add(p);
		MultiSink core = new MultiSink(Arrays.asList(failing, after));
		
		try {
			core.accept(new Packet(new InetSocketAddress("192.0.2.1", 47000), new byte[0]));
			fail("Expected IOException to propagate");
		} catch (IOException e) {
			assertEquals("boom", e.getMessage());
		}
		assertTrue("sink after the failing one must not see the packet", reached.isEmpty());
	}
	
	public void testLaterMutationOfTheCallerListDoesNotAffectUs() throws Exception {
		List<Packet> received = new ArrayList<Packet>();
		List<ThrowingConsumer<Packet, IOException>> sinks = new ArrayList<ThrowingConsumer<Packet, IOException>>();
		MultiSink core = new MultiSink(sinks);
		sinks.add(p -> received.add(p));
		
		core.accept(new Packet(new InetSocketAddress("192.0.2.1", 47000), new byte[0]));
		
		assertTrue("MultiSink copied the list at construction", received.isEmpty());
	}
}
