package net.nuke24.s46.c15010;

import java.io.IOException;
import java.io.OutputStream;

public interface OutputStreamable {
	/** Writes to the stream without closing it. */
	public void outputTo(OutputStream os) throws IOException;
}
