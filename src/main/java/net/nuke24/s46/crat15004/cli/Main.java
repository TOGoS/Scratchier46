package net.nuke24.s46.crat15004.cli;

import net.nuke24.s46.crat15004.Version;

/**
 * Command-line entry point.
 */
public final class Main {
	private Main() {
	}
	
	public static void main(String[] args) {
		if (args.length == 0) {
			usage();
			System.exit(1);
		}
		String command = args[0];
		String[] rest = new String[args.length - 1];
		System.arraycopy(args, 1, rest, 0, rest.length);
		
		if ("version".equals(command)) {
			System.out.println("togetl " + Version.VERSION);
			return;
		}
		if ("help".equals(command) || "--help".equals(command) || "-h".equals(command)) {
			usage();
			return;
		}
		if ("load".equals(command)) {
			System.exit(LoadCommand.run(rest));
			return;
		}
		System.err.println("Unknown command: " + command);
		usage();
		System.exit(1);
	}
	
	private static void usage() {
		System.err.println("Usage: togetl <command> [options]");
		System.err.println();
		System.err.println("Commands:");
		System.err.println("  load      Load TOGETLTSV streams into SQLite");
		System.err.println("  version   Print the version");
		System.err.println("  help      Print this message");
		System.err.println();
		System.err.println("Run 'togetl load --help' for options.");
	}
}
