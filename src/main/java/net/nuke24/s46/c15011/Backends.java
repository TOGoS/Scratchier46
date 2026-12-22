package net.nuke24.s46.c15011;

import java.io.IOException;
import java.io.PrintStream;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.function.Function;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * Registry of known backend names. To plug in a new backend, add an
 * entry to {@link #FACTORIES} and it becomes addressable by name
 * from the CLI.
 */
public final class Backends {
	public static final String DEFAULT_NAME = "print";
	
	private static final Map<String, Function<PrintStream, ThrowingConsumer<Packet, IOException>>> FACTORIES;
	static {
		Map<String, Function<PrintStream, ThrowingConsumer<Packet, IOException>>> factories =
			new LinkedHashMap<String, Function<PrintStream, ThrowingConsumer<Packet, IOException>>>();
		factories.put("print", TextPrintBackend::new);
		// Frozen at first use; the registry is shared, module-scope state.
		FACTORIES = Collections.unmodifiableMap(factories);
	}
	
	public static String names() {
		return String.join(",", FACTORIES.keySet());
	}
	
	public static ThrowingConsumer<Packet, IOException> create(String name, PrintStream out) {
		Function<PrintStream, ThrowingConsumer<Packet, IOException>> factory = FACTORIES.get(name);
		if (factory == null) {
			throw new IllegalArgumentException(
				"Unknown backend: " + name + " (known: " + names() + ")"
			);
		}
		return factory.apply(out);
	}
}
