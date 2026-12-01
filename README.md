# Scratchier46-C15007: single-pass file scanner

Scans files and dumps out everything that can be derived from a
single pass through the byte stream. Each extractor is an independent
push-sink; all of them consume the same stream in one pass, and files
are processed in parallel.

Output is JSON-lines: one object per file, mapping derived property
names to their text representations. (A packed-octet representation
is a possible future alternative; the flat text dictionary is meant
to translate cleanly into it later.)

`bitprint` is treated as the stream's primary identifier:
see <https://www.nuke24.net/docs/2015/HashURNs.html>.

## Usage

    mvn package
    java -jar target/s46-c15007-0.0.0.jar [options] path...

Options:

- `--extractors=name,name|all` -- which extractors to run (default: all)
- `--jobs=N` -- process N files concurrently (default 1, which keeps
  output in path order)

Directories are walked recursively. A file that fails to scan emits
`{"file":...,"error":...}` instead of its properties.

Current extractors: see `Extractors.java` (bitprint first; more land in
following commits -- crc32, inetChecksum, gitobject, first16/last16,
format-line sniffing, PNG comments, image dimensions, ID3v2 metadata).

## Development

    make test       # fetch bitprint-identified fixtures + run tests
    make demo       # scan sample files, pretty-print results

Tests that need real-world sample files are gated on fixture presence
and skip when the fixtures have not been downloaded; the download uses
the vendored TJFetcher, so fetched blobs are hash-verified before being
trusted. See AGENT-DEVLOG.md for the running implementation notes.
