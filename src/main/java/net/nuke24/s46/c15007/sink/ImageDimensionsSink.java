package net.nuke24.s46.c15007.sink;

import java.util.Optional;
import java.util.function.Consumer;

import net.nuke24.s46.c15007.grok.GrokResult;
import net.nuke24.s46.c15007.grok.Predicates;

/**
 * Dimensions for the common non-PNG raster formats: GIF, BMP, and JPEG.
 * (PNG dimensions come from {@link PngSink}, which parses deeper than
 * this sink does; input identifying itself as PNG is ignored here so the
 * two never write the same predicates.)
 *
 * <p>Pushes, on a hit: imageFormat ("gif"|"bmp"|"jpeg") and
 * imageDimensions ("&lt;w&gt;px,&lt;h&gt;px"). Anything else produces
 * nothing, and the sink quits early once the leading bytes rule out
 * every supported signature.
 *
 * <p>GIF/BMP dimensions sit in the first 26 bytes; JPEG needs a marker
 * walk (the SOF holding dimensions can hide behind arbitrary APP
 * segments such as EXIF/XMP). The walk consumes FF bytes inside
 * collected fields literally -- FF only starts a marker in FIND/CODE
 * modes -- so a width like 0xFFxx can't confuse it.
 */
public final class ImageDimensionsSink implements ByteSink {
	private static final int HEAD_CAP = 26; // farthest byte any gif/bmp dim field needs
	
	private static final int HEAD = 0, JPEG = 1, DONE = 2;
	
	// JPEG marker-walk modes.
	private static final int J_FIND = 0, J_CODE = 1, J_LEN = 2, J_SKIP = 3, J_SOF = 4;
	
	private int phase = HEAD;
	private final byte[] head = new byte[HEAD_CAP];
	private int filled = 0;
	
	private int jMode = J_FIND;
	private final byte[] collect = new byte[8];
	private int collectNeed = 0, collectFilled = 0;
	private long skipRemaining = 0;
	
	private final Consumer<GrokResult<?>> results;
	
	public ImageDimensionsSink(Consumer<GrokResult<?>> results) {
		this.results = results;
	}
	
	public @Override void accept(Optional<ByteSequence> item) {
		if (!item.isPresent() || phase == DONE) return; // results land mid-stream, not on EOF
		ByteSequence chunk = item.get();
		for (int i = 0; i < chunk.length() && phase != DONE; i++) {
			int b = chunk.unsignedAt(i);
			if (phase == HEAD) headByte(b);
			else jpegByte(b);
		}
	}
	
	// ---- head sniffing (GIF/BMP/PNG-reject/JPEG-start) ----
	
	private void headByte(int b) {
		if (filled < HEAD_CAP) head[filled] = (byte) b;
		filled++;
		switch (filled) {
			case 2:
				if (head[0] == (byte) 0x89 && head[1] == 'P') { phase = DONE; return; } // PNG
				if (head[0] == (byte) 0xFF && head[1] == (byte) 0xD8) {
					phase = JPEG; // SOI consumed; J_FIND already the initial mode
				}
				return;
			case 4:
				if (!gifPrefix() && !bmpPrefix()) phase = DONE;
				return;
			case 6:
				if (gifPrefix() && !gifMagic()) phase = DONE;
				return;
			case 10:
				if (gifMagic()) finishGif();
				else if (!bmpPrefix()) phase = DONE;
				return;
			case HEAD_CAP:
				if (bmpPrefix()) finishBmp();
				phase = DONE;
				return;
			default:
				return;
		}
	}
	
	private boolean gifPrefix() {
		return head[0] == 'G' && head[1] == 'I' && head[2] == 'F' && head[3] == '8';
	}
	
	private boolean gifMagic() {
		return gifPrefix() && (head[4] == '7' || head[4] == '9') && head[5] == 'a';
	}
	
	private boolean bmpPrefix() {
		return head[0] == 'B' && head[1] == 'M';
	}
	
	private void finishGif() {
		results.accept(Predicates.IMAGE_FORMAT.result("gif"));
		results.accept(Predicates.IMAGE_DIMENSIONS.result(le16(6) + "px," + le16(8) + "px"));
		phase = DONE;
	}
	
	private void finishBmp() {
		long dibSize = le32(14) & 0xFFFFFFFFL;
		if (dibSize == 12) { // classic BITMAPCOREHEADER: 16-bit dimensions
			results.accept(Predicates.IMAGE_FORMAT.result("bmp"));
			results.accept(Predicates.IMAGE_DIMENSIONS.result(le16(18) + "px," + le16(20) + "px"));
		} else if (dibSize >= 40) { // NT BITMAPINFOHEADER and later: 32-bit dimensions
			results.accept(Predicates.IMAGE_FORMAT.result("bmp"));
			results.accept(Predicates.IMAGE_DIMENSIONS.result(le32(18) + "px," + le32(22) + "px"));
		}
	}
	
	// ---- JPEG marker walk ----
	
	private void jpegByte(int b) {
		switch (jMode) {
			case J_FIND:
				if (b == 0xFF) jMode = J_CODE;
				break;
			case J_CODE: {
				if (b == 0xFF) break; // fill
				if (b == 0x00 || b == 0x01 || (b >= 0xD0 && b <= 0xD9)) {
					jMode = J_FIND; // standalone: unlabeled fill, TEM, RSTn, SOI/EOI
					break;
				}
				if (isSof(b)) startCollect(7, true); // len(2) precision(1) h(2) w(2)
				else startCollect(2, false);         // segment length pair
				break;
			}
			case J_LEN:
			case J_SOF:
				if (consumeCollect(b)) {
					if (jMode == J_SOF) {
						parseSof();
					} else {
						int len = (collect[0] & 0xFF) << 8 | collect[1] & 0xFF;
						if (len < 2) { phase = DONE; break; } // malformed length: give up
						skipRemaining = len - 2;
						jMode = skipRemaining > 0 ? J_SKIP : J_FIND;
					}
				}
				break;
			case J_SKIP:
				skipRemaining--;
				if (skipRemaining == 0) jMode = J_FIND;
				break;
			default:
				throw new IllegalStateException("jpeg mode " + jMode);
		}
	}
	
	private void startCollect(int need, boolean sof) {
		collectNeed = need;
		collectFilled = 0;
		jMode = sof ? J_SOF : J_LEN;
	}
	
	private boolean consumeCollect(int b) {
		collect[collectFilled] = (byte) b;
		collectFilled++;
		collectNeed--;
		return collectNeed == 0;
	}
	
	private void parseSof() {
		int height = (collect[3] & 0xFF) << 8 | collect[4] & 0xFF;
		int width = (collect[5] & 0xFF) << 8 | collect[6] & 0xFF;
		results.accept(Predicates.IMAGE_FORMAT.result("jpeg"));
		results.accept(Predicates.IMAGE_DIMENSIONS.result(width + "px," + height + "px"));
		phase = DONE;
	}
	
	private static boolean isSof(int b) {
		return (b >= 0xC0 && b <= 0xC3) || (b >= 0xC5 && b <= 0xC7)
			|| (b >= 0xC9 && b <= 0xCB) || (b >= 0xCD && b <= 0xCF);
	}
	
	private int le16(int off) {
		return (head[off] & 0xFF) | (head[off + 1] & 0xFF) << 8;
	}
	
	private int le32(int off) {
		return (head[off] & 0xFF) | (head[off + 1] & 0xFF) << 8
			| (head[off + 2] & 0xFF) << 16 | (head[off + 3] & 0xFF) << 24;
	}
}
