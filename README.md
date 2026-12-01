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

A directory is walked recursively. Each record's first key is
`sourceUri` -- a `file:` URI for the scanned path (relative paths
resolved, spaces percent-encoded; a future non-file input would
occupy the same field with the same meaning). A file that fails to
scan emits `{"sourceUri":...,"error":...}` instead of its properties.

Current extractors (CLI selectors): bitprint, sha1, md5, gitobject,
crc32, inetChecksum, first16, last16, formatLine (`#format` URI /
shebang / `%PDF-`), png (dimensions + tEXt/zTXt/iTXt comments),
imageDimensions (GIF/BMP/JPEG), id3v2 (text frames). More land as
needed; FLAC/OGG metadata and PDF fields are natural next additions.

## Output property naming

Each record's first key is `sourceUri`. Everything else is keyed by a
**predicate URI**: "what is X of the thing" -- X is the key, the value
is the thing itself in its most natural Java representation (raw digest
bytes, a number, a literal string). Keys live in a dated tag namespace,
e.g. `tag:nuke24.net,2026-12:s46:c15007:bitprint`.

When a value's natural type needs an encoding to be textual, the key
carries a URI-like `|<encoding>` annotation rather than a glommed-on
suffix:

```
"tag:nuke24.net,2026-12:s46:c15007:sha1Digest|hex": "a9993e..."
```

One predicate may fan out to several encodings. `crc32` yields both
`crc32|hex` (what classic QuickSFV `.sfv` lines record) and
`crc32|signedDecimal` (the variant some `.sfv` writers emit) from a
single computed value. Literal-valued predicates -- `shebang`,
`imageFormat`, `pngText:*`, `id3v2:*` -- need no annotation, and
`imageDimensions` rides as the self-describing `"<w>px,<h>px"`.

Crucially, sinks push bare predicates and typed values; all naming and
encoding lives in `output/JsonRenderer.java`. A future packed-octet
format consumes that same typed bag, so nothing about the extraction
layer changes when we add one.

## Development

    make test       # fetch bitprint-identified fixtures + run tests
    make demo       # scan sample files, pretty-print results

Tests that need real-world sample files are gated on fixture presence
and skip when the fixtures have not been downloaded; the download uses
the vendored TJFetcher, so fetched blobs are hash-verified before being
trusted. See AGENT-DEVLOG.md for the running implementation notes.
