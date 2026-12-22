package net.nuke24.s46.c15011;

import java.io.IOException;
import java.io.PrintStream;
import java.net.InetSocketAddress;
import java.net.SocketAddress;
import java.nio.ByteBuffer;
import java.nio.charset.CharacterCodingException;
import java.nio.charset.CharsetDecoder;
import java.nio.charset.CodingErrorAction;
import java.nio.charset.StandardCharsets;

import net.nuke24.tscript34.p0010.ThrowingConsumer;

/**
 * The starter backend: prints each datagram as a framed block --
 * a line of {@link #FRAME_CHARACTER_COUNT} '#', then the header
 * lines ({@code source} and {@code content-length}), a blank line,
 * the payload content, then the same frame line again.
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
		out.print("source ");
		out.print(formatSender(packet.getSender()));
		out.print('\n');
		out.print("content-length ");
		out.print(payload.length);
		out.print('\n');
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
	
	/**
	 * Formats a sender as {@code host:port}, wrapping the host in
	 * square brackets (IPv6 style) when it contains a colon.
	 * Non-{@link InetSocketAddress} senders fall back to their
	 * toString. getHostString is used so no reverse lookup can stall
	 * the receive path.
	 */
	static String formatSender(SocketAddress sender) {
		if (sender instanceof InetSocketAddress) {
			InetSocketAddress inetSender = (InetSocketAddress)sender;
			String host = inetSender.getHostString();
			if (host.indexOf(':') >= 0) host = "[" + compressIpv6(host) + "]";
			return host + ":" + inetSender.getPort();
		}
		return String.valueOf(sender);
	}
	
	/**
	 * Compresses the expanded form returned by InetAddress
	 * (e.g. {@code 2001:db8:0:0:0:0:0:1}) to its RFC 5952 text
	 * form ({@code 2001:db8::1}): the longest run of zero groups,
	 * leftmost on a tie and only when it spans two or more groups,
	 * becomes "::".  Anything that is not eight ':'-separated groups
	 * (already-compressed input, dotted forms, empty groups) is
	 * returned unchanged; a "%scope" suffix rides along untouched.
	 */
	static String compressIpv6(String hostAddress) {
		int scopeIndex = hostAddress.indexOf('%');
		String addressPart = scopeIndex >= 0 ? hostAddress.substring(0, scopeIndex) : hostAddress;
		String scopePart = scopeIndex >= 0 ? hostAddress.substring(scopeIndex) : "";
		String[] groups = addressPart.split(":", -1);
		if (groups.length != 8) return hostAddress;
		int bestStart = -1;
		int bestLength = 0;
		int runStart = -1;
		int runLength = 0;
		for (int i = 0; i < groups.length; i++) {
			if (isZeroGroup(groups[i])) {
				if (runStart < 0) runStart = i;
				runLength++;
				if (runLength > bestLength) {
					bestStart = runStart;
					bestLength = runLength;
				}
			} else {
				runStart = -1;
				runLength = 0;
			}
		}
		if (bestLength <= 1) return hostAddress;
		StringBuilder sb = new StringBuilder();
		for (int i = 0; i < bestStart; i++) {
			if (i > 0) sb.append(':');
			sb.append(groups[i]);
		}
		sb.append("::");
		for (int i = bestStart + bestLength; i < groups.length; i++) {
			if (i > bestStart + bestLength) sb.append(':');
			sb.append(groups[i]);
		}
		return sb.toString() + scopePart;
	}
	
	private static boolean isZeroGroup(String group) {
		if (group.isEmpty()) return false;
		for (int i = 0; i < group.length(); i++) {
			if (group.charAt(i) != '0') return false;
		}
		return true;
	}
}
