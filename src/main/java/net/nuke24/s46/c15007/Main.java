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

import net.nuke24.s46.c15007.grok.Grokker;
import net.nuke24.s46.c15007.grok.Scan;
import net.nuke24.s46.c15007.grok.Scan.ScanResult;
import net.nuke24.s46.c15007.output.JsonRenderer;
import net.nuke24.s46.c15007.util.JsonLines;

/**
 * CLI: scan each given file (or each file under each given directory,
 * recursively) once through the selected grokkers; print one JSON
 * object per file, as JSON-lines, to stdout.
 *
 * <p>Every field comes from the SAME path a library caller uses:
 * {@link Scan#grokFile} to collect typed {@code GrokResults}, and
 * {@link JsonRenderer#render} to spell them as predicate-URI keys with
 * {@code |encoding} annotations. Main adds only the {@code sourceUri}
 * header field and the per-file {@code error} fallback.
 *
 * <p>Usage: {@code scan [options] path...}
 * <ul>
 *   <li>{@code --extractors=name,name} -- which grokkers to run (default: all)</li>
 *   <li>{@code --jobs=N} -- file-level parallelism; 1 (default) keeps output
 *       in path order, N>1 emits in completion order</li>
 * </ul>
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
		
		final Grokker grokker;
		try {
			grokker = Extractors.select(extractorNames);
		} catch (IllegalArgumentException e) {
			err.println(e.getMessage());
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
		
		ExecutorService pool = jobs == 1 ? null : Executors.newFixedThreadPool(jobs);
		final AtomicInteger errorCount = new AtomicInteger();
		for (final Path file : files) {
			Runnable task = () -> {
				if (!scanAndPrint(file, grokker, out)) errorCount.incrementAndGet();
			};
			if (pool == null) task.run();
			else pool.submit(task);
		}
		if (pool != null) {
			pool.shutdown();
			pool.awaitTermination(Long.MAX_VALUE, TimeUnit.NANOSECONDS);
		}
		return errorCount.get() > 0 ? 1 : 0;
	}
	
	private static final Object outLock = new Object();
	
	private static boolean scanAndPrint(Path file, Grokker grokker, PrintStream out) {
		Map<String, String> record = new LinkedHashMap<String, String>();
		record.put("sourceUri", Scan.sourceUriOf(file).toString());
		boolean ok = true;
		try {
			ScanResult result = Scan.grokFile(file, grokker);
			record.putAll(JsonRenderer.render(result.results));
		} catch (Exception e) {
			record.put("error", e.getClass().getSimpleName() + ": " + e.getMessage());
			ok = false;
		}
		synchronized (outLock) {
			out.println(JsonLines.encode(record));
		}
		return ok;
	}
	
	private static void usage(PrintStream err) {
		err.println("usage: scan [--extractors=" + Extractors.names() + "|all] [--jobs=N] path...");
	}
}
