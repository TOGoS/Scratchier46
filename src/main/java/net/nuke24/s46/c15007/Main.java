package net.nuke24.s46.c15007;

import java.io.IOException;
import java.io.PrintStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicInteger;
import java.util.stream.Stream;

import net.nuke24.s46.c15007.sink.ByteSink;
import net.nuke24.s46.c15007.sink.FileContext;
import net.nuke24.s46.c15007.util.JsonLines;

/**
 * CLI: scan each given file (or each file under each given directory,
 * recursively) once through the selected extractors; print one JSON
 * object per file, as JSON-lines, to stdout.
 *
 * <p>Usage: {@code scan [options] path...}
 * <ul>
 *   <li>{@code --extractors=name,name} -- default: all</li>
 *   <li>{@code --jobs=N} -- file-level parallelism; 1 (default) keeps
 *       output in path order, N>1 emits in completion order</li>
 * </ul>
 *
 * <p>A file that fails to open/scan mid-way produces
 * {@code {"file":...,"error":...}} instead of properties, and sets exit
 * code 1. Usage errors exit with code 2.
 */
public final class Main {
	public static void main(String[] args) throws Exception {
		System.exit(run(args, System.out, System.err));
	}
	
	public static int run(String[] args, PrintStream out, PrintStream err) throws Exception {
		List<String> extractorNames = Arrays.asList("all");
		int jobs = 1;
		List<Path> paths = new ArrayList<Path>();
		
		for (int i = 0; i < args.length; i++) {
			String arg = args[i];
			if (arg.equals("--help") || arg.equals("-h")) {
				usage(err);
				return 0;
			} else if (arg.startsWith("--extractors=")) {
				extractorNames = Arrays.asList(arg.substring("--extractors=".length()).split(","));
			} else if (arg.startsWith("--jobs=")) {
				jobs = Integer.parseInt(arg.substring("--jobs=".length()));
			} else if (arg.startsWith("-")) {
				err.println("Unknown option: " + arg);
				usage(err);
				return 2;
			} else {
				paths.add(Paths.get(arg));
			}
		}
		
		if (paths.isEmpty()) {
			usage(err);
			return 2;
		}
		if (jobs < 1) jobs = 1;
		
		List<Extractors.Entry> selected;
		try {
			selected = Extractors.select(extractorNames);
		} catch (IllegalArgumentException e) {
			err.println(e.getMessage());
			return 2;
		}
		if (selected.isEmpty()) {
			err.println("No extractors selected (known: " + Extractors.names() + ")");
			return 2;
		}
		
		List<Path> files = new ArrayList<Path>();
		for (Path path : paths) {
			if (Files.isDirectory(path)) {
				try (Stream<Path> walk = Files.walk(path)) {
					walk.filter(Files::isRegularFile).sorted().forEach(files::add);
				}
			} else {
				files.add(path);
			}
		}
		
		// Parallelism is per-file; each file's sinks run inline in its task.
		ExecutorService pool = jobs == 1 ? null : Executors.newFixedThreadPool(jobs);
		final AtomicInteger errorCount = new AtomicInteger();
		for (final Path file : files) {
			final List<Extractors.Entry> extractorList = selected;
			Runnable task = () -> {
				if (!scanAndPrint(file, extractorList, out)) errorCount.incrementAndGet();
			};
			if (pool == null) {
				task.run();
			} else {
				pool.submit(task);
			}
		}
		if (pool != null) {
			pool.shutdown();
			pool.awaitTermination(Long.MAX_VALUE, TimeUnit.NANOSECONDS);
		}
		return errorCount.get() > 0 ? 1 : 0;
	}
	
	private static final Object outLock = new Object();
	
	private static boolean scanAndPrint(Path file, List<Extractors.Entry> extractors, PrintStream out) {
		Map<String, String> record = new LinkedHashMap<String, String>();
		record.put("sourceUri", sourceUriOf(file));
		boolean ok = true;
		try {
			long size;
			try {
				size = Files.size(file);
			} catch (IOException e) {
				size = -1;
			}
			FileContext context = new FileContext(file, size);
			Map<String, String> results = new LinkedHashMap<String, String>();
			List<ByteSink> sinks = new ArrayList<ByteSink>();
			for (Extractors.Entry entry : extractors) {
				sinks.add(entry.factory.create(results, context));
			}
			FileScanner.scan(file, sinks);
			record.putAll(results);
		} catch (Exception e) {
			record.put("error", e.getClass().getSimpleName() + ": " + e.getMessage());
			ok = false;
		}
		synchronized (outLock) {
			out.println(JsonLines.encode(record));
		}
		return ok;
	}
	
	/**
	 * A `file:` URI for the scanned path. We emit a URI rather than the raw
	 * path so the field is honestly a reference to the *source* (resolvable,
	 * location-flavoured) and so that future non-file inputs -- http URIs,
	 * bitprint URNs, pipes -- slot into the same `sourceUri` column.
	 * Path.toUri yields an absolute file: URI (relative paths resolved
	 * against the CWD, no link-following that could fail on absent files);
	 * the fallback keeps us honest if an exotic provider balks.
	 */
	static String sourceUriOf(Path path) {
		try {
			return path.toUri().toString();
		} catch (RuntimeException e) {
			return path.toAbsolutePath().toUri().toString();
		}
	}
	
	private static String knownNames() { return Extractors.names(); }
	
	private static void usage(PrintStream err) {
		err.println("usage: scan [--extractors=" + knownNames() + "|all] [--jobs=N] path...");
	}
}
