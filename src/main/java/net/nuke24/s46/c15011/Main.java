package net.nuke24.s46.c15011;

import java.io.IOException;
import java.io.PrintStream;
import java.net.DatagramSocket;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.UnknownHostException;
import java.util.ArrayList;
import java.util.List;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * CLI: listen for UDP datagrams on each bound address and hand
 * every packet to every selected backend.
 *
 * <p>Usage: {@code helo-listen [options] [--bind=<host>:<port>]...}
 * <ul>
 *   <li>{@code --bind=<host>:<port>} -- a local address to bind;
 *       repeat to listen on several at once. {@code *} means all
 *       interfaces (IPv4 and IPv6); IPv6 hosts are written in
 *       brackets: {@code [::1]:9999}. With no --bind at all the
 *       tool warns and exits 0 immediately.</li>
 *   <li>{@code --backend=name} -- a backend to feed; repeat to fan
 *       out to several. Every packet from every bound address is
 *       delivered to every backend. Default: print</li>
 * </ul>
 *
 * <p>There is deliberately no default port: --bind carries it.
 * Stdout carries only the backend output; status, warning, and
 * usage messages go to stderr (usage for {@code --help} goes to
 * stdout).
 */
public final class Main {
	/** What the arguments asked for; nothing is bound or opened yet. */
	static final class Config {
		final boolean helpRequested;
		final List<InetSocketAddress> bindPoints;
		final List<String> backendNames;
		
		Config(
			boolean helpRequested,
			List<InetSocketAddress> bindPoints,
			List<String> backendNames
		) {
			this.helpRequested = helpRequested;
			this.bindPoints = bindPoints;
			this.backendNames = backendNames;
		}
	}
	
	private static void usage(PrintStream stream) {
		stream.println("usage: helo-listen [--bind=<host>:<port>]... [--backend=" + Backends.names() + "]...");
	}
	
	private static IllegalArgumentException badBind(String bindSpec) {
		return new IllegalArgumentException(
			"Bad --bind value (expected <host>:<port>; * = all interfaces; IPv6 in brackets): "
				+ bindSpec
		);
	}
	
	private static int parsePort(String portText) {
		int port;
		try {
			port = Integer.parseInt(portText);
		} catch (NumberFormatException e) {
			throw new IllegalArgumentException("Not a port number: " + portText);
		}
		if (port < 0 || port > 65535) {
			throw new IllegalArgumentException("Port out of range (0-65535): " + port);
		}
		return port;
	}
	
	/**
	 * Parses a {@code <host>:<port>} bind spec into a bind point:
	 * {@code *:9999} binds all interfaces (IPv4 and IPv6),
	 * {@code [2001:db8::1]:9999} binds a bracketed IPv6 host, and
	 * hostnames and IPv4 literals appear unbracketed.  Throws
	 * IllegalArgumentException with a usage-style message for
	 * anything else.
	 */
	static InetSocketAddress parseBindSpec(String bindSpec) {
		final String hostText;
		final String portText;
		if (bindSpec.startsWith("[")) {
			int closeBracket = bindSpec.indexOf(']');
			if (closeBracket < 0
					|| closeBracket + 1 >= bindSpec.length()
					|| bindSpec.charAt(closeBracket + 1) != ':') {
				throw badBind(bindSpec);
			}
			hostText = bindSpec.substring(1, closeBracket);
			portText = bindSpec.substring(closeBracket + 2);
		} else {
			int colon = bindSpec.lastIndexOf(':');
			if (colon < 0) throw badBind(bindSpec);
			hostText = bindSpec.substring(0, colon);
			portText = bindSpec.substring(colon + 1);
			// Two or more colons and no brackets: an unbracketed IPv6 host.
			if (hostText.indexOf(':') >= 0) throw badBind(bindSpec);
		}
		if (hostText.isEmpty() || portText.isEmpty()) throw badBind(bindSpec);
		int port = parsePort(portText);
		if (hostText.equals("*")) return new InetSocketAddress(port);
		try {
			return new InetSocketAddress(InetAddress.getByName(hostText), port);
		} catch (UnknownHostException e) {
			throw new IllegalArgumentException("Unrecognized bind address: " + hostText);
		}
	}
	
	/**
	 * Collects bind points and backend names from the arguments.
	 * {@code --help} short-circuits: whatever follows it is not
	 * examined.  Throws IllegalArgumentException with a usage-style
	 * message on anything unrecognized.
	 */
	static Config parseArgs(String[] args) {
		List<InetSocketAddress> bindPoints = new ArrayList<InetSocketAddress>();
		List<String> backendNames = new ArrayList<String>();
		for (int i = 0; i < args.length; i++) {
			String arg = args[i];
			if (arg.equals("--help") || arg.equals("-h")) {
				return new Config(true, bindPoints, backendNames);
			} else if (arg.startsWith("--backend=")) {
				backendNames.add(arg.substring("--backend=".length()));
			} else if (arg.startsWith("--bind=")) {
				bindPoints.add(parseBindSpec(arg.substring("--bind=".length())));
			} else if (arg.startsWith("-")) {
				throw new IllegalArgumentException("Unknown option: " + arg);
			} else {
				throw new IllegalArgumentException("Unexpected extra argument: " + arg);
			}
		}
		return new Config(false, bindPoints, backendNames);
	}
	
	public static int run(String[] args, PrintStream out, PrintStream err) {
		final Config config;
		try {
			config = parseArgs(args);
		} catch (IllegalArgumentException e) {
			err.println(e.getMessage());
			usage(err);
			return 2;
		}
		if (config.helpRequested) {
			usage(out);
			return 0;
		}
		
		if (config.bindPoints.isEmpty()) {
			// Valid but pointless: warn and leave rather than idle forever.
			err.println("warning: no --bind given; nothing to listen on");
			return 0;
		}
		if (config.backendNames.isEmpty()) config.backendNames.add(Backends.DEFAULT_NAME);
		
		final List<ThrowingConsumer<Packet, IOException>> backends =
			new ArrayList<ThrowingConsumer<Packet, IOException>>();
		try {
			for (String backendName : config.backendNames) {
				backends.add(Backends.create(backendName, out));
			}
		} catch (IllegalArgumentException e) {
			err.println(e.getMessage());
			return 2;
		}
		// The core speaks the same protocol toward backends as the
		// listener speaks toward it, fanning every packet out to all.
		ThrowingConsumer<Packet, IOException> core = new MultiSink(backends);
		
		List<DatagramSocket> sockets = new ArrayList<DatagramSocket>();
		for (InetSocketAddress bindPoint : config.bindPoints) {
			try {
				sockets.add(new DatagramSocket(bindPoint));
			} catch (IOException e) {
				// Fail fast: close what we already have and report.
				err.println("Could not listen on " + bindPoint + ": " + e);
				closeAll(sockets);
				return 1;
			}
		}
		for (DatagramSocket socket : sockets) {
			err.println(
				"Listening on " + socket.getLocalSocketAddress()
					+ " (backends: " + String.join(",", config.backendNames) + ")"
			);
		}
		try {
			UDPListener.listen(sockets, core);
			return 0;
		} catch (IOException e) {
			err.println("Listener stopped: " + e);
			return 1;
		} finally {
			closeAll(sockets);
		}
	}
	
	private static void closeAll(List<DatagramSocket> sockets) {
		for (DatagramSocket socket : sockets) {
			socket.close();
		}
	}
	
	public static void main(String[] args) {
		System.exit(run(args, System.out, System.err));
	}
}
