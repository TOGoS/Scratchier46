package net.nuke24.s46.c15011;

import java.io.IOException;
import java.io.PrintStream;
import java.nio.ByteBuffer;
import java.nio.charset.CharacterCodingException;
import java.nio.charset.CharsetDecoder;
import java.nio.charset.CodingErrorAction;
import java.nio.charset.StandardCharsets;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * The starter backend: prints each payload to the output stream as a
 * framed block -- a line of {@link #FRAME_CHARACTER_COUNT} '#'
 * characters, the payload content, then the same frame line again.
 *
 * <p>Payloads that decode as UTF-8 text (without stray control
 * characters) print as-is; anything else prints as a one-line
 * {@code <N non-text bytes: hex...>} summary.
 */
public final class TextPrintBackend implements ThrowingConsumer<Packet, IOException> {
	public static final char FRAME_CHARACTER = '#';
	public static final int FRAME_CHARACTER_COUNT = 63;
	public static final String FRAME = repeat(FRAME_CHARACTER, FRAME_CHARACTER_COUNT);
	
	private static final char[] HEX_DIGITS = "0123456789abcdef".toCharArray();
	private static final int HEX_PREVIEW_LIMIT = 64;
	
	private final PrintStream out;
	
	public TextPrintBackend(PrintStream out) {
		this.out = out;
	}
	
	public @Override void accept(Packet packet) {
		byte[] payload = packet.getPayload();
		String text = tryDecodeText(payload);
		String body = text != null ? text : describeNonText(payload);
		out.print(FRAME);
		out.print('\n');
		out.print(body);
		if (body.isEmpty() || body.charAt(body.length() - 1) != '\n') out.print('\n');
		out.print(FRAME);
		out.print('\n');
		out.flush();
	}
	
	private static String repeat(char character, int count) {
		StringBuilder sb = new StringBuilder(count);
		for (int i = 0; i < count; i++) sb.append(character);
		return sb.toString();
	}
	
	/**
	 * Returns the payload as a String if it is plausible text
	 * (well-formed UTF-8; no control characters other than tab/CR/LF),
	 * else null.
	 */
	static String tryDecodeText(byte[] payload) {
		CharsetDecoder decoder = StandardCharsets.UTF_8.newDecoder()
			.onMalformedInput(CodingErrorAction.REPORT)
			.onUnmappableCharacter(CodingErrorAction.REPORT);
		final String text;
		try {
			text = decoder.decode(ByteBuffer.wrap(payload)).toString();
		} catch (CharacterCodingException e) {
			return null;
		}
		for (int i = 0; i < text.length(); i++) {
			char c = text.charAt(i);
			if (c == '\t' || c == '\n' || c == '\r') continue;
			if (c < 0x20 || c == 0x7f) return null;
		}
		return text;
	}
	
	private static String describeNonText(byte[] payload) {
		StringBuilder hex = new StringBuilder();
		int previewLength = Math.min(payload.length, HEX_PREVIEW_LIMIT);
		for (int i = 0; i < previewLength; i++) {
			hex.append(HEX_DIGITS[(payload[i] >> 4) & 0xf]);
			hex.append(HEX_DIGITS[payload[i] & 0xf]);
		}
		if (previewLength < payload.length) hex.append("...");
		return "<" + payload.length + " non-text bytes: " + hex + ">";
	}
}
