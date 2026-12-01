package net.nuke24.s46.c15007.sink;

import junit.framework.TestCase;

/**
 * ByteSequence is a view, not an owner: set() moves it, the bytes stay
 * shared. These tests pin the accessor behavior and the reuse semantics
 * that the whole ByteSink contract rests on.
 */
public class ByteSequenceTest extends TestCase {
	public void testEmptyDefault() {
		ByteSequence empty = new ByteSequence();
		assertEquals(0, empty.length());
		try {
			empty.at(0);
			fail("at() on empty sequence should throw");
		} catch (IndexOutOfBoundsException expected) {}
	}
	
	public void testOfWholeArray() {
		byte[] bytes = {1, 2, 3, 4};
		ByteSequence seq = ByteSequence.of(bytes);
		assertEquals(4, seq.length());
		assertEquals((byte) 3, seq.at(2));
		assertSame(bytes, seq.array());
	}
	
	public void testWindowAccessors() {
		byte[] bytes = {0, 10, 20, 30, 40, 0};
		ByteSequence seq = new ByteSequence(bytes, 2, 3);
		assertEquals(3, seq.length());
		assertEquals(2, seq.offset());
		assertEquals((byte) 20, seq.at(0));
		assertEquals((byte) 30, seq.at(1));
		assertEquals((byte) 40, seq.at(2));
		try {
			seq.at(3);
			fail("at() past window end should throw");
		} catch (IndexOutOfBoundsException expected) {}
		try {
			seq.at(-1);
			fail("at() before window start should throw");
		} catch (IndexOutOfBoundsException expected) {}
	}
	
	public void testUnsignedAt() {
		ByteSequence seq = ByteSequence.of(new byte[] {(byte) 0xFF, (byte) 0x80, 0x7F, 0x01});
		assertEquals(255, seq.unsignedAt(0));
		assertEquals(128, seq.unsignedAt(1));
		assertEquals(127, seq.unsignedAt(2));
		assertEquals(1, seq.unsignedAt(3));
	}
	
	public void testSetMovesTheView() {
		byte[] first = {1, 2, 3};
		byte[] second = {9, 8, 7, 6};
		ByteSequence seq = new ByteSequence(first, 0, 3);
		seq.set(second, 1, 2);
		assertEquals(2, seq.length());
		assertEquals((byte) 8, seq.at(0));
		assertEquals((byte) 7, seq.at(1));
	}
	
	public void testSetValidatesBounds() {
		ByteSequence seq = new ByteSequence();
		try {
			seq.set(new byte[4], 2, 3); // offset+length runs off the end
			fail("out-of-range set() should throw");
		} catch (IndexOutOfBoundsException expected) {}
		try {
			seq.set(new byte[4], -1, 2);
			fail("negative offset should throw");
		} catch (IndexOutOfBoundsException expected) {}
		try {
			seq.set(new byte[4], 0, -2);
			fail("negative length should throw");
		} catch (IndexOutOfBoundsException expected) {}
	}
	
	public void testMutationIsVisibleThroughView() {
		// Not a contract we *like*, but the one we're stuck with: the array
		// is shared, and drivers overwrite it. Pinned here so that a future
		// "make ByteSequence immutable" change at least shows up as a
		// deliberate edit.
		byte[] buffer = {1, 2, 3};
		ByteSequence seq = ByteSequence.of(buffer);
		buffer[1] = 42;
		assertEquals((byte) 42, seq.at(1));
	}
	
	public void testCopyBytesIsIndependent() {
		byte[] buffer = {1, 2, 3, 4};
		ByteSequence seq = new ByteSequence(buffer, 1, 2);
		byte[] copy = seq.copyBytes();
		assertEquals(2, copy.length);
		assertEquals((byte) 2, copy[0]);
		assertEquals((byte) 3, copy[1]);
		buffer[1] = 99;
		assertEquals((byte) 2, copy[0]); // snapshot unaffected
	}
	
	public void testCopySnapshotsTheView() {
		byte[] buffer = {1, 2, 3};
		ByteSequence seq = ByteSequence.of(buffer);
		ByteSequence snapshot = seq.copy();
		assertEquals(seq, snapshot);
		buffer[0] = 50;
		assertFalse(seq.contentEquals(snapshot));
	}
	
	public void testContentEquals() {
		byte[] a = {1, 2, 3, 0};
		byte[] b = {0, 1, 2, 3};
		ByteSequence seq = new ByteSequence(a, 0, 3);
		assertTrue(seq.contentEquals(new byte[] {1, 2, 3}));
		assertFalse(seq.contentEquals(new byte[] {1, 2}));
		assertTrue(seq.contentEquals(b, 1));
		assertTrue(seq.contentEquals(new ByteSequence(b, 1, 3)));
	}
	
	public void testEqualsAndHashCodeAreContentBased() {
		assertEquals(ByteSequence.of(new byte[] {7, 8}), ByteSequence.of(new byte[] {7, 8}));
		assertFalse(ByteSequence.of(new byte[] {7, 8}).equals(ByteSequence.of(new byte[] {7, 9})));
		assertEquals(ByteSequence.of(new byte[] {7, 8}).hashCode(), ByteSequence.of(new byte[] {7, 8}).hashCode());
	}
	
	public void testToStringShowsHexAndLength() {
		assertEquals("ByteSequence[00ff, len=2]", ByteSequence.of(new byte[] {0, (byte) 0xFF}).toString());
		StringBuilder longish = new StringBuilder();
		byte[] many = new byte[20];
		for (int i = 0; i < many.length; i++) many[i] = (byte) i;
		longish.append("000102030405060708090a0b0c0d0e0f...");
		assertEquals("ByteSequence[" + longish + ", len=20]", ByteSequence.of(many).toString());
	}
}
