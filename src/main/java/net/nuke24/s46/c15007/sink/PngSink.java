package net.nuke24.s46.c15007.sink;

import java.io.ByteArrayOutputStream;
import java.nio.charset.StandardCharsets;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;
import java.util.function.Consumer;
import java.util.zip.DataFormatException;
import java.util.zip.Inflater;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;

/**
 * PNG metadata: dimensions from IHDR, and text from tEXt/zTXt/iTXt
 * chunks (PNG file? extract the comment, if it's in there).
 *
 * <p>Walks the chunk structure as a streaming state machine over the
 * reused chunk windows; IDAT et al. are skipped by byte-count without
 * being stored. Text chunks larger than {@link #TEXT_CHUNK_CAP} are
 * skipped too (comments are small; a giant one is not worth the
 * buffer). A truncated trailing chunk simply contributes nothing.
 *
 * <p>Chunk CRCs are deliberately NOT verified: we're deriving
 * information, not validating transport, and verification would force
 * retaining/feeding bytes we otherwise skip.
 *
 * <p>Pushes: imageFormat ("png"), imageDimensions ("&lt;w&gt;px,&lt;h&gt;px"),
 * and one dynamic pngText.&lt;keyword&gt; per distinct keyword (values
 * literal strings; repeated keywords fold last-wins HERE so the results
 * bag's duplicate predicate check stays about cross-sunk disagreements).
 * The pngComment convenience name is a presentation alias, not a push.
 * Non-PNG input produces nothing.
 */
public final class PngSink implements ByteSink {
	public static final int TEXT_CHUNK_CAP = 64 * 1024;
	
	private static final byte[] SIGNATURE = {(byte) 0x89, 'P', 'N', 'G', '\r', '\n', 0x1A, '\n'};
	
	// State machine phases.
	private static final int SIG = 0, LEN = 1, TYPE = 2, BODY = 3, DISCARD = 4, DEAD = 5;
	
	private int state = SIG;
	private final byte[] sigAccum = new byte[8];
	private final byte[] lenAccum = new byte[4];
	private final byte[] typeAccum = new byte[4];
	private int accumFilled;
	
	private int chunkLen;          // declared body length of the current chunk
	private byte[] body;           // non-null when we're capturing this chunk's body
	private int bodyFilled;
	private long discardRemaining; // bytes to skip in DISCARD (body overflow + CRC)
	private int stateAfterDiscard; // LEN once discard drains (i.e. next chunk)
	
	private final Map<String, String> textChunks = new LinkedHashMap<String, String>();
	private final Consumer<GrokResult<?>> results;
	
	public PngSink(Consumer<GrokResult<?>> results) {
		this.results = results;
	}
	
	private static boolean isTextOrHeader(byte[] type) {
		String t = new String(type, StandardCharsets.US_ASCII);
		return t.equals("IHDR") || t.equals("tEXt") || t.equals("zTXt") || t.equals("iTXt");
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent()) {
			flushText(); // run even past DEAD: collected chunks flush, no-op if none
			return;
		}
		if (state == DEAD) return;
		ByteSequence chunk = item.get();
		int pos = chunk.offset();
		final int end = pos + chunk.length();
		final byte[] a = chunk.array();
		
		while (pos < end && state != DEAD) {
			switch (state) {
				case SIG: {
					pos = accumulate(a, pos, end, sigAccum, 8);
					if (accumFilled < 8) break;
					for (int i = 0; i < 8; i++) {
						if (sigAccum[i] != SIGNATURE[i]) { state = DEAD; break; }
					}
					if (state != DEAD) { state = LEN; accumFilled = 0; }
					break;
				}
				case LEN: {
					pos = accumulate(a, pos, end, lenAccum, 4);
					if (accumFilled < 4) break;
					chunkLen = (lenAccum[0] & 0xFF) << 24 | (lenAccum[1] & 0xFF) << 16
						| (lenAccum[2] & 0xFF) << 8 | (lenAccum[3] & 0xFF);
					accumFilled = 0;
					state = TYPE;
					break;
				}
				case TYPE: {
					pos = accumulate(a, pos, end, typeAccum, 4);
					if (accumFilled < 4) break;
					accumFilled = 0;
					if (chunkLen < 0) { state = DEAD; break; } // > 2^31: malformed
					if (isTextOrHeader(typeAccum) && chunkLen <= TEXT_CHUNK_CAP) {
						body = new byte[chunkLen];
						bodyFilled = 0;
						state = BODY;
					} else {
						discardRemaining = (long) chunkLen + 4; // body + CRC trailer
						stateAfterDiscard = LEN;
						state = DISCARD;
					}
					break;
				}
				case BODY: {
					int take = Math.min(chunkLen - bodyFilled, end - pos);
					System.arraycopy(a, pos, body, bodyFilled, take);
					bodyFilled += take;
					pos += take;
					if (bodyFilled == chunkLen) {
						processChunk();
						body = null;
						discardRemaining = 4; // CRC trailer
						stateAfterDiscard = LEN;
						state = DISCARD;
					}
					break;
				}
				case DISCARD: {
					int take = (int) Math.min(discardRemaining, end - pos);
					pos += take;
					discardRemaining -= take;
					if (discardRemaining == 0) state = stateAfterDiscard;
					break;
				}
				default:
					throw new IllegalStateException("phase " + state);
			}
		}
	}
	
	private int accumulate(byte[] a, int pos, int end, byte[] dest, int want) {
		int take = Math.min(want - accumFilled, end - pos);
		System.arraycopy(a, pos, dest, accumFilled, take);
		accumFilled += take;
		return pos + take;
	}
	
	private void flushText() {
		for (Map.Entry<String, String> text : textChunks.entrySet()) {
			results.accept(Predicates.pngText(text.getKey()).result(text.getValue()));
		}
		textChunks.clear();
	}
	
	private void processChunk() {
		String type = new String(typeAccum, StandardCharsets.US_ASCII);
		if (type.equals("IHDR")) {
			if (bodyFilled >= 13) {
				results.accept(Predicates.IMAGE_FORMAT.result("png"));
				results.accept(Predicates.IMAGE_DIMENSIONS.result(
					be32(body, 0) + "px," + be32(body, 4) + "px"));
			}
			return;
		}
		// Text chunks: keyword \0 ... payload
		int nul = indexOfZero(body, 0);
		if (nul < 0) return; // malformed: no terminator at all
		String keyword = new String(body, 0, nul, StandardCharsets.ISO_8859_1);
		if (keyword.isEmpty()) return;
		String text = extractText(type, nul + 1);
		if (text == null) return;
		textChunks.put(keyword, text); // last-wins fold; pushed at EOF
	}
	
	private String extractText(String type, int from) {
		try {
			if (type.equals("tEXt")) {
				return new String(body, from, body.length - from, StandardCharsets.ISO_8859_1);
			}
			if (type.equals("zTXt")) {
				if (from >= body.length || body[from] != 0) return null; // only zlib method 0
				return new String(inflate(body, from + 1), StandardCharsets.ISO_8859_1);
			}
			if (type.equals("iTXt")) {
				if (from + 2 > body.length) return null;
				int compressionFlag = body[from] & 0xFF;
				int compressionMethod = body[from + 1] & 0xFF;
				int langEnd = indexOfZero(body, from + 2);
				if (langEnd < 0) return null;
				// translated keyword is UTF-8, but we only need its end to find the text:
				int textStart = indexOfZero(body, langEnd + 1);
				if (textStart < 0) return null;
				byte[] raw;
				if (compressionFlag == 0) {
					raw = java.util.Arrays.copyOfRange(body, textStart + 1, body.length);
				} else if (compressionFlag == 1 && compressionMethod == 0) {
					raw = inflate(body, textStart + 1);
				} else {
					return null;
				}
				return new String(raw, StandardCharsets.UTF_8);
			}
		} catch (DataFormatException e) {
			return null; // corrupt compression stream: no metadata rather than garbage
		}
		return null;
	}
	
	private static byte[] inflate(byte[] src, int from) throws DataFormatException {
		Inflater inflater = new Inflater();
		inflater.setInput(src, from, src.length - from);
		ByteArrayOutputStream out = new ByteArrayOutputStream();
		byte[] buf = new byte[4096];
		while (!inflater.finished()) {
			int n = inflater.inflate(buf);
			if (n == 0) break; // truncated stream or needs-input-with-no-progress
			out.write(buf, 0, n);
			if (out.size() > TEXT_CHUNK_CAP * 4) {
				inflater.end();
				throw new DataFormatException("decompressed metadata exceeds cap"); // zip-bomb-ish
			}
		}
		boolean complete = inflater.finished();
		inflater.end();
		if (!complete) throw new DataFormatException("truncated compressed metadata");
		return out.toByteArray();
	}
	
	private static int indexOfZero(byte[] data, int from) {
		for (int i = from; i < data.length; i++) {
			if (data[i] == 0) return i;
		}
		return -1;
	}
	
	private static int be32(byte[] b, int off) {
		return (b[off] & 0xFF) << 24 | (b[off + 1] & 0xFF) << 16 | (b[off + 2] & 0xFF) << 8 | b[off + 3] & 0xFF;
	}
}
