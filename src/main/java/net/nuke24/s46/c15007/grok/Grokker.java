package net.nuke24.s46.c15007.grok;

import java.util.function.Consumer;

import net.nuke24.s46.c15007.sink.ByteSink;

/**
 * The extractor abstraction: a function that, given what's being scanned
 * and somewhere to push results, constructs one ByteSink.
 *
 * <p>This type is closed under composition: bundling N grokkers yields
 * a grokker that fans bytes through a MultiSink over its children (see
 * {@link Grokkers#all}). Individual sinks, registries, and bundles are
 * all the same shape, which keeps the file- and stream-slurping entry
 * points single-purpose.
 */
@FunctionalInterface
public interface Grokker {
	ByteSink create(ScanContext context, Consumer<GrokResult<?>> results);
}
