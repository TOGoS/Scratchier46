package net.nuke24.s46.c15007.sink;

import java.nio.charset.StandardCharsets;
import java.util.Map;
import java.util.Optional;

/**
 * Sniffs the head of the stream for a format-identifying line: the
 * "#format &lt;uri&gt;" first line of TOGoS hash-formats (TEF, TOGETLTSV,
 * TSVFileManifestV1...; see TSoft40 README), a "#!" shebang, or the
 * "%PDF-" magic (which is the binary-format analogue of a first-line
 * format marker).
 *
 * <p>Only the first line is consulted, matching the convention that
 * such markers must appear at the very start ("#!"-followed-by-a-space
 * is a comment, and "# format" likewise). A UTF-8 BOM is skipped; if no
 * newline is found within the sniff cap, no line is assumed (a first
 * "line" of 4 KiB of binary is not a format marker).
 *
 * <p>Properties: formatLine (the whole line) and formatUri for hash-
 * formats; shebang (the whole line, "#!" included) for scripts;
 * pdfVersion for PDFs.
 */
public final class FormatLineSink implements ByteSink {
	public static final int SNIFF_CAP = 4096;
	
	private final byte[] head = new byte[SNIFF_CAP];
	private int filled = 0;
	private boolean fullHead = false;
	private final Map<String, String> results;
	
	public FormatLineSink(Map<String, String> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (item.isPresent()) {
			if (fullHead) return;
			ByteSequence chunk = item.get();
			int take = Math.min(chunk.length(), SNIFF_CAP - filled);
			System.arraycopy(chunk.array(), chunk.offset(), head, filled, take);
			filled += take;
			if (filled == SNIFF_CAP) fullHead = true;
		} else {
			report();
		}
	}
	
	private void report() {
		byte[] bytes = head;
		int len = filled;
		if (len >= 3 && (bytes[0] & 0xFF) == 0xEF && (bytes[1] & 0xFF) == 0xBB && (bytes[2] & 0xFF) == 0xBF) {
			bytes = java.util.Arrays.copyOfRange(head, 3, filled); // strip BOM
			len -= 3;
		}
		if (len >= 5 && new String(bytes, 0, 5, StandardCharsets.US_ASCII).equals("%PDF-")) {
			int nl = indexOfNewline(bytes, len);
			int end = nl >= 0 ? nl : Math.min(len, 5 + 8);
			results.put("pdfVersion", new String(bytes, 5, end - 5, StandardCharsets.US_ASCII));
			return;
		}
		int nl = indexOfNewline(bytes, len);
		if (nl < 0) {
			// No newline seen. That's still a complete (short) line unless we
			// filled the sniff cap without terminating it -- then the "line"
			// may continue past what we kept (and a 4 KiB first line is not a
			// format marker anyway), so give up.
			if (fullHead) return;
			nl = len;
		}
		String line = new String(bytes, 0, nl, StandardCharsets.UTF_8);
		if (line.endsWith("\r")) line = line.substring(0, line.length() - 1);
		if (line.startsWith("#format ")) {
			results.put("formatLine", line);
			results.put("formatUri", line.substring("#format ".length()).trim());
		} else if (line.startsWith("#!")) {
			results.put("shebang", line);
		}
	}
	
	private static int indexOfNewline(byte[] bytes, int len) {
		for (int i = 0; i < len; i++) {
			if (bytes[i] == '\n') return i;
		}
		return -1;
	}
}
