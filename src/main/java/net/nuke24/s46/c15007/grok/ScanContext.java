package net.nuke24.s46.c15007.grok;

import java.net.URI;

/**
 * What a grok run is pointed at: a source reference and, when known
 * up front, its length in bytes.
 *
 * <p>Replaces the earlier FileContext once output spoke of sourceUri
 * rather than file paths: the "what am I grokking" question is answered
 * uniformly for files, HTTP bodies, or bitprint-resolved blobs. Some
 * grokkers need context beyond the bytes -- e.g. the git object hash
 * digests the header "blob &lt;len&gt;\0" before content flows, so it
 * requires a size known in advance.
 *
 * <p>size is -1 when unknown; grokkers that require it should report
 * nothing rather than a guess.
 */
public final class ScanContext {
	private final URI sourceUri;
	private final long size;
	
	public ScanContext(URI sourceUri, long size) {
		this.sourceUri = sourceUri;
		this.size = size;
	}
	
	public URI sourceUri() { return sourceUri; }
	public long size() { return size; }
}
