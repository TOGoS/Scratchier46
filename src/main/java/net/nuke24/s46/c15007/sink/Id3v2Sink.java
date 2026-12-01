package net.nuke24.s46.c15007.sink;

import java.nio.charset.Charset;
import java.nio.charset.StandardCharsets;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;

/**
 * ID3v2 text-frame metadata for streams leading with an "ID3" header
 * (mp3s mostly). Supports v2.2 (3-byte ids/sizes), v2.3, and v2.4
 * (synchsafe sizes); whole-tag unsynchronisation is de-stuffed as a
 * global byte filter, v2.4 per-frame unsync within that frame's
 * region; extended headers and binary frames (APIC etc.) are skipped
 * by byte count without being stored.
 *
 * <p>Pushes one dynamic {@code id3v2.<FRAMEID>} predicate per distinct
 * text frame (T*, literal string values), folded last-wins internally
 * and flushed at end-of-input. The friendly {@code id3.title} style
 * aliases are a presentation concern (see JsonRenderer). Non-ID3
 * input yields nothing; a truncated tag yields whatever frames
 * completed.
 *
 * <p>Skipped rather than trusted: frames bigger than {@link
 * #TEXT_FRAME_CAP}, and frames with grouping/compression/encryption
 * flags (their content isn't plain text anyway, and guessing wrong is
 * worse than saying nothing).
 *
 * <p>Unsynchronisation de-stuffing is in one place: the spec says
 * stuffed zeros count toward every declared size (tag, ext header,
 * frame), so the filter decrements those counters when it drops one.
 */
public final class Id3v2Sink implements ByteSink {
	public static final int TEXT_FRAME_CAP = 64 * 1024;
	
	private static final int HEAD = 0, EXT_LEN = 1, EXT_SKIP = 2, FID = 3, FSZ = 4, FFL = 5, BODY = 6, SKIP = 7, DEAD = 8;
	
	private int state = HEAD;
	private final byte[] head = new byte[10];
	private int filled = 0;
	
	private int version;             // 2, 3, or 4 once the header parsed
	private boolean tagUnsync = false;
	private long tagRemaining = 0;   // bytes left in the tag body (declared/stuffed count)
	
	private final byte[] extLenAccum = new byte[4];
	private int extLenNeed = 0;
	private long extSkip = 0;
	
	private final byte[] idAccum = new byte[4];
	private int idFilled = 0;
	private int idNeed = 0;
	private final byte[] szAccum = new byte[4];
	private int szFilled = 0;
	private int szNeed = 0;
	private final byte[] flagAccum = new byte[2];
	private int flagFilled = 0;
	
	private String frameId = null;
	private long frameSize = 0;      // declared content bytes for the current frame
	private boolean frameUnsync = false;
	private boolean frameDli = false;
	
	private byte[] body = null;      // captured (de-stuffed) frame content, capped
	private int bodyFilled = 0;
	private long rawRemaining = 0;   // declared content bytes still to read
	private int dliRemaining = 0;    // data-length-indicator bytes still to discard
	private boolean prevWasFF = false;
	
	private final Map<String, String> frames = new LinkedHashMap<String, String>(); // fold last-wins
	private final Consumer<GrokResult<?>> results;
	
	public Id3v2Sink(Consumer<GrokResult<?>> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent()) {
			// Even if parsing hit DEAD (tag exhausted its declared size on a
			// frame boundary -- the common clean end), frames collected so
			// far must still flush.
			flushFrames();
			return;
		}
		if (state == DEAD) return;
		ByteSequence chunk = item.get();
		final byte[] a = chunk.array();
		int pos = chunk.offset();
		final int end = pos + chunk.length();
		while (pos < end && state != DEAD) {
			step(a[pos++] & 0xFF);
		}
	}
	
	private void flushFrames() {
		for (Map.Entry<String, String> frame : frames.entrySet()) {
			results.accept(Predicates.id3v2Frame(frame.getKey()).result(frame.getValue()));
		}
		frames.clear();
	}
	
	private void step(int raw) {
		if (state == HEAD) {
			headByte(raw);
			return;
		}
		boolean frameScope = state == BODY || state == SKIP;
		boolean unsyncNow = tagUnsync || (frameScope && frameUnsync);
		if (unsyncNow && raw == 0x00 && prevWasFF) {
			dropByte(); // de-stuffed zero: counted in declared sizes, not in content
			prevWasFF = false;
			return;
		}
		prevWasFF = unsyncNow && raw == 0xFF;
		consumeTagByte();
		switch (state) {
			case EXT_LEN: extLenByte(raw); return;
			case EXT_SKIP:
				extSkip--;
				if (extSkip <= 0) startFrameId();
				return;
			case FID: idByte(raw); return;
			case FSZ: szByte(raw); return;
			case FFL: flagByte(raw); return;
			case BODY: bodyByte(raw); return;
			case SKIP:
				rawRemaining--;
				if (rawRemaining <= 0) finishFrame();
				return;
			default:
				state = DEAD;
		}
	}
	
	/** A byte consumed from the tag that's NOT frame/ext content. */
	private void dropByte() {
		consumeTagByte();
		if (state == BODY || state == SKIP) {
			rawRemaining--;
			if (rawRemaining <= 0) finishFrame();
		} else if (state == EXT_SKIP) {
			extSkip--;
			if (extSkip <= 0) startFrameId();
		}
	}
	
	private void consumeTagByte() {
		if (tagRemaining > 0) tagRemaining--;
	}
	
	private void headByte(int b) {
		head[filled++] = (byte) b;
		if (filled < 10) return;
		if (head[0] != 'I' || head[1] != 'D' || head[2] != '3') { state = DEAD; return; }
		version = head[3] & 0xFF;
		if (version < 2 || version > 4) { state = DEAD; return; } // v2.0/2.1 not worth it
		tagUnsync = (head[5] & 0x80) != 0;
		tagRemaining = (head[6] & 0x7FL) << 21 | (head[7] & 0x7FL) << 14
			| (head[8] & 0x7FL) << 7 | head[9] & 0x7FL;
		prevWasFF = false;
		boolean hasExt = (head[5] & 0x40) != 0;
		if (hasExt && version == 2) { state = DEAD; return; } // v2.2 ext layout undefined: bail
		if (!hasExt) { startFrameId(); return; }
		state = EXT_LEN;
		extLenNeed = 4;
	}
	
	private void extLenByte(int b) {
		extLenAccum[4 - extLenNeed] = (byte) b;
		extLenNeed--;
		if (extLenNeed > 0) return;
		long size;
		if (version == 4) {
			for (int i = 0; i < 4; i++) {
				if ((extLenAccum[i] & 0x80) != 0) { state = DEAD; return; } // invalid synchsafe
			}
			size = (extLenAccum[0] & 0x7FL) << 21 | (extLenAccum[1] & 0x7FL) << 14
				| (extLenAccum[2] & 0x7FL) << 7 | extLenAccum[3] & 0x7FL;
			extSkip = size - 4; // v2.4 extended-header size includes the size field itself
		} else {
			size = (extLenAccum[0] & 0xFFL) << 24 | (extLenAccum[1] & 0xFFL) << 16
				| (extLenAccum[2] & 0xFFL) << 8 | extLenAccum[3] & 0xFFL;
			extSkip = size; // v2.3 size counts everything after the size field
		}
		if (extSkip < 0 || extSkip > tagRemaining) { state = DEAD; return; }
		if (extSkip == 0) startFrameId();
		else state = EXT_SKIP;
	}
	
	private void startFrameId() {
		idFilled = 0;
		idNeed = version == 2 ? 3 : 4;
		state = FID;
	}
	
	private void idByte(int b) {
		if (b == 0) { // zero pad byte: remaining tag space is padding
			state = DEAD;
			return;
		}
		if (b < 0x20 || b > 0x7E) { // frame ids are printable ASCII
			state = DEAD; // unknown structure: stop rather than wander
			return;
		}
		idAccum[idFilled++] = (byte) b;
		if (idFilled < idNeed) return;
		frameId = new String(idAccum, 0, idNeed, StandardCharsets.US_ASCII);
		szFilled = 0;
		szNeed = version == 2 ? 3 : 4;
		state = FSZ;
	}
	
	private void szByte(int b) {
		szAccum[szFilled++] = (byte) b;
		if (szFilled < szNeed) return;
		frameSize = parseSize();
		if (frameSize < 0) { state = DEAD; return; }
		if (version >= 3) {
			flagFilled = 0;
			state = FFL;
		} else {
			armBody(false); // v2.2: no frame flags
		}
	}
	
	private void flagByte(int b) {
		flagAccum[flagFilled++] = (byte) b;
		if (flagFilled < 2) return;
		int flags = (flagAccum[0] & 0xFF) << 8 | flagAccum[1] & 0xFF;
		boolean skipFrame;
		if (version == 4) {
			// byte1: %abc00000 preservation/read-only; byte2: %00i00000? no --
			// 2.4 frame flags: bit2 (0x0004) format unsync, bit1 (0x0002) DLI,
			// byte2 bit7 (0x8000) compression, bit6 (0x4000) encryption,
			// bit5 (0x2000) grouping identity.
			frameUnsync = (flags & 0x0004) != 0;
			frameDli = (flags & 0x0002) != 0;
			skipFrame = (flags & 0xE000) != 0; // compression/encryption/grouping
		} else {
			// v2.3: byte2 bit7 (0x0080) compression, bit6 (0x0040) encryption,
			// bit5 (0x0020) grouping. Unsync is whole-tag only in 2.3.
			frameUnsync = false;
			frameDli = false;
			skipFrame = (flags & 0x00E0) != 0;
		}
		armBody(skipFrame);
	}
	
	private void armBody(boolean skipFrame) {
		if (frameSize > tagRemaining) { state = DEAD; return; } // extends past the tag
		if (skipFrame) { // can't yield plain text from this; skip its bytes and move on
			body = null;
			rawRemaining = frameSize;
			state = SKIP;
			return;
		}
		boolean isText = frameId.charAt(0) == 'T';
		if (isText && frameSize <= TEXT_FRAME_CAP) {
			body = new byte[(int) frameSize];
			bodyFilled = 0;
			dliRemaining = frameDli ? (int) Math.min(4, frameSize) : 0;
			rawRemaining = frameSize;
			prevWasFF = false; // frame-scope unsync restarts per frame
			state = BODY;
		} else {
			body = null;
			rawRemaining = frameSize;
			state = SKIP;
		}
	}
	
	private void bodyByte(int b) {
		if (dliRemaining > 0) { // the (synchsafe, FF-free) data length indicator comes first
			dliRemaining--;
			rawRemaining--;
			if (rawRemaining <= 0) finishFrame();
			return;
		}
		if (bodyFilled < body.length) body[bodyFilled++] = (byte) b;
		rawRemaining--;
		if (rawRemaining <= 0) finishFrame();
	}
	
	private void finishFrame() {
		if (body != null && bodyFilled > 0) storeFrameText();
		body = null;
		if (tagRemaining <= 0) state = DEAD;
		else startFrameId();
	}
	
	private long parseSize() {
		if (version == 2) {
			return (szAccum[0] & 0xFFL) << 16 | (szAccum[1] & 0xFFL) << 8 | szAccum[2] & 0xFFL;
		}
		if (version == 4) {
			for (int i = 0; i < 4; i++) {
				if ((szAccum[i] & 0x80) != 0) return -1; // invalid synchsafe
			}
			return (szAccum[0] & 0x7FL) << 21 | (szAccum[1] & 0x7FL) << 14
				| (szAccum[2] & 0x7FL) << 7 | szAccum[3] & 0x7FL;
		}
		return (szAccum[0] & 0xFFL) << 24 | (szAccum[1] & 0xFFL) << 16
			| (szAccum[2] & 0xFFL) << 8 | szAccum[3] & 0xFFL;
	}
	
	private void storeFrameText() {
		int enc = body[0] & 0xFF;
		String value = decodeText(body, 1, bodyFilled, enc);
		if (value == null || value.isEmpty()) return;
		frames.put(frameId, value); // last-wins fold within the sink; flushed at EOF
	}
	
	private static String decodeText(byte[] b, int from, int len, int enc) {
		try {
			if (enc == 0) { // ISO-8859-1, NUL-terminated
				int end = from;
				while (end < len && b[end] != 0) end++;
				return new String(b, from, end - from, StandardCharsets.ISO_8859_1);
			}
			if (enc == 3) { // UTF-8, NUL-terminated
				int end = from;
				while (end < len && b[end] != 0) end++;
				return new String(b, from, end - from, StandardCharsets.UTF_8);
			}
			if (enc == 1 || enc == 2) { // UTF-16 (1: with BOM; 2: LE without BOM)
				int start = from;
				Charset cs;
				if (enc == 2) {
					cs = StandardCharsets.UTF_16LE;
				} else if (len - from >= 2 && (b[from] & 0xFF) == 0xFF && (b[from + 1] & 0xFF) == 0xFE) {
					cs = StandardCharsets.UTF_16LE;
					start = from + 2;
				} else if (len - from >= 2 && (b[from] & 0xFF) == 0xFE && (b[from + 1] & 0xFF) == 0xFF) {
					cs = StandardCharsets.UTF_16BE;
					start = from + 2;
				} else {
					cs = StandardCharsets.UTF_16LE; // spec mandates a BOM; tools write LE without one
				}
				int i = start;
				while (i + 1 < len) {
					if (b[i] == 0 && b[i + 1] == 0) break; // null terminator
					i += 2;
				}
				return new String(b, start, i - start, cs);
			}
		} catch (Exception malformed) {
			return null; // drop the frame, not the tag
		}
		return null; // unknown encoding
	}
}
