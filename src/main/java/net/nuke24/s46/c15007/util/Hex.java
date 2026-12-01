package net.nuke24.s46.c15007.util;

/** Lowercase-hex encoding/decoding of byte arrays. */
public final class Hex {
	private static final char[] DIGITS = "0123456789abcdef".toCharArray();
	
	private Hex() {}
	
	public static String encode(byte[] bytes) {
		return encode(bytes, 0, bytes.length);
	}
	
	public static String encode(byte[] bytes, int offset, int length) {
		StringBuilder sb = new StringBuilder(length * 2);
		for (int i = 0; i < length; i++) {
			int b = bytes[offset + i] & 0xFF;
			sb.append(DIGITS[b >>> 4]).append(DIGITS[b & 0xF]);
		}
		return sb.toString();
	}
	
	public static byte[] decode(String hex) {
		if ((hex.length() & 1) != 0) throw new IllegalArgumentException("Odd-length hex string: " + hex);
		byte[] bytes = new byte[hex.length() / 2];
		for (int i = 0; i < bytes.length; i++) {
			int hi = Character.digit(hex.charAt(i * 2), 16);
			int lo = Character.digit(hex.charAt(i * 2 + 1), 16);
			if (hi < 0 || lo < 0) throw new IllegalArgumentException("Non-hex char in " + hex);
			bytes[i] = (byte) ((hi << 4) | lo);
		}
		return bytes;
	}
}
