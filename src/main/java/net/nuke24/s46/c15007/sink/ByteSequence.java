package net.nuke24.s46.c15007.sink;

import java.util.Arrays;

/**
 * A window onto a {@code byte[]}: (array, offset, length) kept together so
 * that buffers can be passed to sinks without copying them.
 *
 * <p>Instances are meant to be REUSED by whoever owns them: a driver
 * typically holds one ByteSequence per file scan, calls
 * {@link #set(byte[], int, int)} before each push, and overwrites the same
 * backing array as it reads. Receivers must therefore treat an accepted
 * ByteSequence as valid only until their {@code accept()} returns; see the
 * {@link ByteSink} contract. Copy bytes out via {@link #copyBytes()} or
 * {@link #copy()} to retain them.
 */
public final class ByteSequence {
	private byte[] array;
	private int offset;
	private int length;
	
	/** An empty sequence over an empty array. */
	public ByteSequence() {
		this(new byte[0], 0, 0);
	}
	
	public ByteSequence(byte[] array, int offset, int length) {
		set(array, offset, length);
	}
	
	/** A sequence covering the whole array (the array is shared, not copied). */
	public static ByteSequence of(byte[] array) {
		return new ByteSequence(array, 0, array.length);
	}
	
	/**
	 * Moves this view onto the given window of the given (shared) array.
	 * This is the mutation that makes ByteSequence re-usable; it is the
	 * reason sinks must not store the views they receive.
	 */
	public void set(byte[] array, int offset, int length) {
		if (offset < 0 || length < 0 || offset + length > array.length) {
			throw new IndexOutOfBoundsException(
					"offset " + offset + " + length " + length + " invalid for array of length " + array.length);
		}
		this.array = array;
		this.offset = offset;
		this.length = length;
	}
	
	public int length() { return length; }
	public int offset() { return offset; }
	
	/** The backing array, shared and mutable; pair with offset()/length(). */
	public byte[] array() { return array; }
	
	public byte at(int index) {
		if (index < 0 || index >= length) {
			throw new IndexOutOfBoundsException("index " + index + " not in [0," + length + ")");
		}
		return array[offset + index];
	}
	
	/** {@link #at(int)} with the byte read as an unsigned value in [0,255]. */
	public int unsignedAt(int index) {
		return at(index) & 0xFF;
	}
	
	/** A copy of exactly the bytes in this window. */
	public byte[] copyBytes() {
		return Arrays.copyOfRange(array, offset, offset + length);
	}
	
	/** A snapshot: a new ByteSequence over a private copy of these bytes. */
	public ByteSequence copy() {
		return new ByteSequence(copyBytes(), 0, length);
	}
	
	/** Whether this window's bytes match the whole of the given array. */
	public boolean contentEquals(byte[] other) {
		if (other.length != length) return false;
		return contentEquals(other, 0);
	}
	
	public boolean contentEquals(byte[] other, int otherOffset) {
		for (int i = 0; i < length; i++) {
			if (array[offset + i] != other[otherOffset + i]) return false;
		}
		return true;
	}
	
	public boolean contentEquals(ByteSequence other) {
		if (other.length != length) return false;
		return contentEquals(other.array, other.offset);
	}
	
	/**
	 * Content-based equality (see the caveat in hashCode's doc).
	 */
	@Override
	public boolean equals(Object other) {
		if (!(other instanceof ByteSequence)) return false;
		return contentEquals((ByteSequence) other);
	}
	
	/**
	 * Content-based, so it changes when a reused instance is re-set;
	 * do not use mutable ByteSequences as hash keys. (This class is mostly
	 * a value type in tests, where snapshots are fine, and a transient
	 * view in production, where it's never hashed.)
	 */
	@Override
	public int hashCode() {
		int hash = 1;
		for (int i = 0; i < length; i++) hash = 31 * hash + array[offset + i];
		return hash;
	}
	
	/** Debug form: up to 16 bytes of hex plus the full length. */
	@Override
	public String toString() {
		StringBuilder sb = new StringBuilder("ByteSequence[");
		int shown = Math.min(length, 16);
		final String hexDigits = "0123456789abcdef";
		for (int i = 0; i < shown; i++) {
			int b = unsignedAt(i);
			sb.append(hexDigits.charAt(b >>> 4)).append(hexDigits.charAt(b & 0xF));
		}
		if (length > shown) sb.append("...");
		sb.append(", len=").append(length).append(']');
		return sb.toString();
	}
}
