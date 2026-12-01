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

Current extractors: bitprint, sha1, md5, gitobject, crc32 (+ the
`sfv` signed-decimal rendering), inetChecksum, first16, last16,
formatLine (`#format` URI / shebang / `%PDF-`), png (dimensions +
tEXt/zTXt/iTXt comments), imageDimensions (GIF/BMP/JPEG), id3v2 (text
frames + friendly aliases). More land as needed; FLAC/OGG metadata and
PDF fields are natural next additions.

## Output property naming

Keys carry their representation where that's not already obvious:

- URI/URN-shaped values end in `Uri`/`Urn`: `bitprintUrn`, `sha1Urn`,
  `gitObjectUri`, and (when present) `formatUri` -- the suffix marks
  that the value is a self-identifying URI, not bare bytes.
- Hex encodings of byte sequences or numbers end in `Hex`: `md5Hex`,
  `crc32Hex`, `inetChecksumHex`, `first16Hex`, `last16Hex`.
- Plain literals take no suffix: `shebang`, `formatLine`, `imageFormat`,
  `pdfVersion`, `pngComment`, `pngText.*`, `id3v2.*`, `id3.*`.
- A few are self-describing or convention-bound: `sfv` is the CRC-32
  as signed decimal (some .sfv writers' style; classic QuickSFV .sfv
  hex lines match `crc32Hex` directly), and `imageDimensions` is
  `"&lt;width&gt;px,&lt;height&gt;px"`.

## Development

    make test       # fetch bitprint-identified fixtures + run tests
    make demo       # scan sample files, pretty-print results

Tests that need real-world sample files are gated on fixture presence
and skip when the fixtures have not been downloaded; the download uses
the vendored TJFetcher, so fetched blobs are hash-verified before being
trusted. See AGENT-DEVLOG.md for the running implementation notes.
