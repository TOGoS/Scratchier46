package net.nuke24.s46.c15007.sink;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Optional;

import junit.framework.TestCase;

/** MultiSink is the generic fan-out: every item to every child, in order. */
public class MultiSinkTest extends TestCase {
	private static class Recorder<T> implements Sink<T> {
		final List<String> log = new ArrayList<String>();
		
		public @Override void accept(Optional<T> item) {
			log.add(item.map(String::valueOf).orElse("<eof>"));
		}
	}
	
	public void testFanOutPreservesOrder() {
		Recorder<String> a = new Recorder<String>();
		Recorder<String> b = new Recorder<String>();
		Sink<String> multi = new MultiSink<String>(Arrays.asList(a, b));
		
		multi.accept(Optional.of("one"));
		multi.accept(Optional.of("two"));
		multi.accept(Optional.empty());
		
		assertEquals(Arrays.asList("one", "two", "<eof>"), a.log);
		assertEquals(a.log, b.log);
	}
	
	public void testEndMarkerForwardedOncePerChild() {
		Recorder<Integer> only = new Recorder<Integer>();
		Sink<Integer> multi = new MultiSink<Integer>(Arrays.asList(only));
		multi.accept(Optional.empty());
		assertEquals(Arrays.asList("<eof>"), only.log);
	}
	
	public void testNoChildrenIsFine() {
		Sink<String> multi = new MultiSink<String>(Arrays.asList());
		multi.accept(Optional.of("ignored"));
		multi.accept(Optional.empty());
	}
	
	public void testSinksAreSinkCompatible() {
		// Lambdas and Consumer<Optional<T>> targets interoperate.
		List<String> seen = new ArrayList<String>();
		Sink<String> fromLambda = item -> seen.add(item.orElse("eof"));
		fromLambda.accept(Optional.of("x"));
		fromLambda.accept(Optional.empty());
		assertEquals(Arrays.asList("x", "eof"), seen);
	}
}
