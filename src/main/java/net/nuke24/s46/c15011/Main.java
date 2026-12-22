package net.nuke24.s46.c15011;

import java.io.IOException;
import java.io.PrintStream;
import java.net.DatagramSocket;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.UnknownHostException;
import java.util.Collections;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * CLI: listen for UDP datagrams on the bound address and hand each
 * one to the selected backend.
 *
 * <p>Usage: {@code helo-listen [options] --bind=<host>:<port>}
 * <ul>
 *   <li>{@code --bind=<host>:<port>} -- address to bind; required.
 *       {@code *} means all interfaces (IPv4 and IPv6); IPv6 hosts
 *       are written in brackets: {@code [::1]:9999}</li>
 *   <li>{@code --backend=name} -- backend to feed (default: print)</li>
 * </ul>
 *
 * <p>There is deliberately no default port: --bind carries it, and
 * --bind is required. Stdout carries only the backend's output;
 * status and usage messages go to stderr (usage for {@code --help}
 * goes to stdout).
 */
public final class Main {
	private static void usage(PrintStream stream) {
		stream.println("usage: helo-listen [--backend=" + Backends.names() + "] --bind=<host>:<port>");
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
	
	public static int run(String[] args, PrintStream out, PrintStream err) {
		InetSocketAddress bindPoint = null;
		String backendName = Backends.DEFAULT_NAME;
		
		for (int i = 0; i < args.length; i++) {
			String arg = args[i];
			if (arg.equals("--help") || arg.equals("-h")) {
				usage(out);
				return 0;
			} else if (arg.startsWith("--backend=")) {
				backendName = arg.substring("--backend=".length());
			} else if (arg.startsWith("--bind=")) {
				String bindSpec = arg.substring("--bind=".length());
				if (bindPoint != null) {
					err.println("Only one --bind option is supported for now");
					usage(err);
					return 2;
				}
				try {
					bindPoint = parseBindSpec(bindSpec);
				} catch (IllegalArgumentException e) {
					err.println(e.getMessage());
					usage(err);
					return 2;
				}
			} else if (arg.startsWith("-")) {
				err.println("Unknown option: " + arg);
				usage(err);
				return 2;
			} else {
				err.println("Unexpected extra argument: " + arg);
				usage(err);
				return 2;
			}
		}
		
		if (bindPoint == null) {
			err.println("Missing required --bind=<host>:<port>");
			usage(err);
			return 2;
		}
		
		final ThrowingConsumer<Packet, IOException> backend;
		try {
			backend = Backends.create(backendName, out);
		} catch (IllegalArgumentException e) {
			err.println(e.getMessage());
			return 2;
		}
		// The core speaks the same protocol toward backends as the
		// listener speaks toward it; today it fans out to one.
		ThrowingConsumer<Packet, IOException> core =
			new MultiSink(Collections.singletonList(backend));
			
		try (DatagramSocket socket = new DatagramSocket(bindPoint)) {
			err.println("Listening on " + socket.getLocalSocketAddress() + " (backend: " + backendName + ")");
			UDPListener.listen(socket, core);
			return 0;
		} catch (IOException e) {
			err.println("Could not listen on " + bindPoint + ": " + e);
			return 1;
		}
	}
	
	public static void main(String[] args) {
		System.exit(run(args, System.out, System.err));
	}
}
