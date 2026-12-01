package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;

/**
 * A push-sink, in the style of TSoft40's {@code 2026/ai-coding/push-sinks.md}:
 * receives {@code Optional.of(item)} for each input item, then
 * {@code Optional.empty()} exactly once at end of input.
 *
 * <p>End-of-input contract: by the time a sink returns from handling the
 * empty marker, it must have produced everything it ever will and
 * forwarded the marker to any downstream (it is never called again).
 * Only the driver injects the marker; "no data right now" is not an end.
 *
 * <p>Extending {@code Consumer<Optional<T>>} rather than declaring a fresh
 * accept() keeps sinks, sinks-wrapped-in-lambdas, and generic fan-out
 * structures like {@link MultiSink} all mutually assignable.
 */
@FunctionalInterface
public interface Sink<T> extends Consumer<Optional<T>> {
}
