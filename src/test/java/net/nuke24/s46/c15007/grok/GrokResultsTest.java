package net.nuke24.s46.c15007.grok;

import junit.framework.TestCase;

/** Keys type-check their values at construction; bags reject duplicates. */
public class GrokResultsTest extends TestCase {
	@SuppressWarnings({"rawtypes", "unchecked"}) // method-scoped: covers rogue.result() below too
	public void testKeyResultTypeChecksValue() {
		// With correctly-typed keys, mismatches don't even COMPILE (that's
		// the point); this proves the runtime backstop for callers who
		// bypass generics with raw types -- the declared Class<?> token
		// still guards key.result(value).
		GrokResultKey rogue = new GrokResultKey(Predicates.CRC32.uri(), Long.class);
		try {
			rogue.result("not a long");
			fail("type mismatch should throw");
		} catch (IllegalArgumentException expected) {
			assertTrue(expected.getMessage(), expected.getMessage().contains("crc32"));
		}
	}
	
	public void testTypedFetchRoundTrips() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.SHA1_DIGEST.result(new byte[] {1, 2, 3}));
		byte[] raw = bag.value(Predicates.SHA1_DIGEST);
		assertEquals(3, raw.length);
		assertTrue(bag.has(Predicates.SHA1_DIGEST));
		assertFalse(bag.has(Predicates.BITPRINT_DIGEST));
	}
	
	public void testDuplicatePredicateThrows() {
		final GrokResults bag = new GrokResults();
		bag.push(Predicates.SHEBANG.result("#!/bin/sh"));
		try {
			bag.push(Predicates.SHEBANG.result("#!/bin/dash"));
			fail("duplicate predicate should throw");
		} catch (IllegalStateException expected) {
			assertTrue(expected.getMessage(), expected.getMessage().contains("shebang"));
		}
	}
	
	public void testDynamicKeysAreDistinctByUri() {
		GrokResultKey<String> a = Predicates.pngText("Author");
		GrokResultKey<String> b = Predicates.pngText("Comment");
		GrokResultKey<String> a2 = Predicates.pngText("Author");
		assertFalse(a.equals(b));
		assertEquals(a, a2);
		assertEquals(a.hashCode(), a2.hashCode());
		assertEquals(a.uri() + "|hex", a.withEncoding("hex"));
	}
	
	public void testAsMapIsReadOnlyView() {
		GrokResults bag = new GrokResults();
		bag.push(Predicates.SHEBANG.result("#!/bin/sh"));
		try {
			bag.asMap().put(Predicates.SHEBANG, "hijinks");
			fail("asMap must be unmodifiable");
		} catch (UnsupportedOperationException expected) {}
	}
}
