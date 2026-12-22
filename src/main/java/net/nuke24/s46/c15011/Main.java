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
 * CLI: listen for UDP datagrams on the given port and hand each one
 * to the selected backend.
 *
 * <p>Usage: {@code helo-listen [options] port}
 * <ul>
 *   <li>{@code --backend=name} -- backend to feed (default: print)</li>
 *   <li>{@code --bind=address} -- local address to bind; the default
 *       is the wildcard, and IPv6 literals are accepted
 *       (e.g. {@code --bind=::})</li>
 * </ul>
 *
 * <p>There is deliberately no default port: the port argument is
 * required. Stdout carries only the backend's output; status and
 * usage messages go to stderr (usage for {@code --help} goes to
 * stdout).
 */
public final class Main {
	private static void usage(PrintStream stream) {
		stream.println("usage: helo-listen [--backend=" + Backends.names() + "] [--bind=address] port");
	}
	
	public static int run(String[] args, PrintStream out, PrintStream err) {
		int port = -1;
		InetAddress bindAddress = null;
		String backendName = Backends.DEFAULT_NAME;
		
		for (int i = 0; i < args.length; i++) {
			String arg = args[i];
			if (arg.equals("--help") || arg.equals("-h")) {
				usage(out);
				return 0;
			} else if (arg.startsWith("--backend=")) {
				backendName = arg.substring("--backend=".length());
			} else if (arg.startsWith("--bind=")) {
				String bindText = arg.substring("--bind=".length());
				try {
					bindAddress = InetAddress.getByName(bindText);
				} catch (UnknownHostException e) {
					err.println("Unrecognized bind address: " + bindText);
					usage(err);
					return 2;
				}
			} else if (arg.startsWith("-")) {
				err.println("Unknown option: " + arg);
				usage(err);
				return 2;
			} else if (port < 0) {
				try {
					port = Integer.parseInt(arg);
				} catch (NumberFormatException e) {
					err.println("Not a port number: " + arg);
					usage(err);
					return 2;
				}
				if (port > 65535) {
					err.println("Port out of range (0-65535): " + port);
					usage(err);
					return 2;
				}
			} else {
				err.println("Unexpected extra argument: " + arg);
				usage(err);
				return 2;
			}
		}
		
		if (port < 0) {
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
		
		InetSocketAddress bindPoint = bindAddress == null
			? new InetSocketAddress(port)
			: new InetSocketAddress(bindAddress, port);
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
