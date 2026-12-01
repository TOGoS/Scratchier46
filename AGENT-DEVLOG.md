# AGENT-DEVLOG for Scratchier46-C15007

## 2026-12-01T13 - Kickoff: push-sink framework and the bitprint port - Spiker Qwen (Qwen3.8 Flash)

Allocated C15007, branched orphan worktree
`subtrees/c15007/master`, package root `net.nuke24.s46.c15007`.

### Framework decisions (from the planning chat)

- Extractors are `ByteSink = Sink<ByteSequence>`, i.e.
  `Consumer<Optional<ByteSequence>>` with the TSoft40 push-sinks
  contract. Results are push-reported: sinks take the file's shared
  `Map<String,String>` at construction and write into it when they
  receive the end-of-input marker.
- Concurrency is synchronous fan-out (`MultiSink`) at the chunk level,
  with parallelism across files (`--jobs=N`). A threaded MultiSink was
  explicitly deferred; nothing in the sink contract precludes adding
  one later.
- Immutability of passed chunks: the buffer AND the ByteSequence view
  are driver-owned and re-used; the "don't store it, it changes under
  your feet" contract lives in the `ByteSink` javadoc, which is (as the
  architect put it) maybe the only sane place it can live, since Java
  has no `readonly byte[]`.
- The generic fan-out stayed named `MultiSink` (it is `Sink<T>`-typed);
  the byte-specialized one is `MultiByteSink`. (Renamed mid-flight on
  architect feedback -- the original `MultiSink` was misnamespaced
  generic.)

### Bitprint

Bitprint here follows ContentCouch: SHA-1 + TigerTree (THEX), NOT
MD5-based, rendered `urn:bitprint:<Base32(sha1)>.<Base32(tigertree)>`
with RFC 3548 alphabet, unpadded, uppercase.
Source: nuke24.net/docs/2015/HashURNs.html plus S0036's ported Bitzi
public-domain code (`Base32`, `Tiger`, `TigerTree`, `BitprintDigest`,
`HashURIScheme` + scheme impls), vendored into `net.nuke24.s46.c15007.hash`
with original headers intact.

Verification, all in `HashKnownAnswersTest` / `DigestSinkTest` /
`MainTest`:

- "Hello, world!" ->
  `urn:bitprint:SQ5HALIG6NCZTLXB7DNI56PXFFQDDVUZ.276TET7NAXG7FVCDQWOENOX4VABJSZ4GBV7QATQ`
  (the doc's example) matches to the full 32+39 chars.
- Real fetched blobs from the TOGoS corpus match their recorded URNs
  through `java -jar ... /tmp/s46-scan-testdata/*`:
  the 4495-byte PNG (single Tiger leaf) and the 11642499-byte mp3
  (multi-layer tree) both hit exactly. Fixture-based regression tests
  for these land with the Makefile fixture targets in commit 2.

### Dead ends kept, for the record

- First `FileScannerTest` draft used `String.repeat` (Java 11) on a
  Java 8 target -- wouldn't have compiled for real; caught before
  commit... actually caught at compile time now, fine. It also had a
  nonsense `MessageDigestShim` "oracle" that just called the class
  under test again; replaced with a direct `BitprintDigest` oracle.
- A private static helper named `run(String...)` inside a JUnit 3
  TestCase silently shadowed/collided confusingly with
  `TestCase.run()`; renamed to `runMain`.
- JUnit 3 has no `assertArrayEquals`; used `assertTrue(Arrays.equals(...))`.
- `Files.newInputStream` throws `NoSuchFileException`, not the
  `FileInputStream`-style `FileNotFoundException` I first asserted.
- Java's lexer eats `\u` escapes in comments, so a comment mentioning
  "\u-escape" must not actually write backslash-u (illegal-escape
  compile error).

### Notes

- It turns out the "next commits" roadmap I sketched here was
  optimistic about ordering; PNG/JPEG dimensions and ID3v2 are still
  pending as of 2026-12-01T14 (see the entry below for what landed).
  The crc32/inet/gitobject/first/last/format-line set and the fixture
  pipeline did ship as planned.

## 2026-12-01T14 - Simple extractors, fixture pipeline, demo - Spiker Qwen (Qwen3.8 Flash)

Added to the registry: sha1, md5, gitobject, crc32, inetChecksum,
first16, last16, formatLine. Plus Makefile / scripts/fetch-fixtures.sh
/ scripts/fixtures.txt / scripts/demo.sh / tools/TJFetcher.jar.

### Decisions and details

- `x-git-object` (nuke24.net/docs/2014/GitObjectURIScheme.html) needs
  the blob length to build its `"blob <len>\0"` digest prefix *before*
  streaming starts, so it's the reason `FileContext.size()` exists.
  On size/actual mismatch it reports nothing rather than a wrong hash.
- inetChecksum folds only at EOF (long holds 2^47 fine); odd tail
  carries across chunk boundaries; empty stream => 0xFFFF.
- FormatLineSink: first line only; BOM stripped; no-newline short
  stream = complete line, cap-filled no-newline = not-a-marker;
  `%PDF-` magic gives `pdfVersion`. Keys: formatLine, formatUri,
  shebang, pdfVersion.
- TJFetcher vendored at tools/TJFetcher.jar
  (urn:bitprint:6PCDGTXB2A5JHLWU7WBPPAVGFYEFH3NQ.Q2ZCB4V6END7JOGGO2F4NGJX3EAG5RVZQWPXTCI
  per its own .urn file; local copy's sha1-base32 verified to match).
  Its `-repo` must be given *including* the `/uri-res/N2R?` suffix --
  this jar concatenates repo+urn directly (the `uri-res` line in
  Fetcher.java belongs to another code path). `make test` chains
  `fixtures:` first, so download+test is the one-liner requested;
  fetch failures are warnings only and gated tests skip.

### Wrong turns kept

- testCarryFolding asserted 0001 for 3x 0xFFFF words; hand math was
  wrong (0x2FFFD folds to 0xFFFF, complement 0x0000). Fixed the test,
  not the (correct) sink.
- The "append checksum verifies to zero" property test first used
  1001 (odd) bytes -- data+cksum stays odd, breaking the alignment
  assumption in the test's own comment. Switched to even length.
- `@SafeVarargs` on MultiSink's constructor is silently ineffective on
  Java 8 (constructors are only allowed that annotation since Java 9),
  which the JDK-21 lint dutifully reported despite the annotation.
  Now `@SuppressWarnings({"varargs","unchecked"})` with a why-comment;
  the array is copied immediately so the suppression is honest.
  (MultiByteSink's `ByteSink...` is reifiable but its @SafeVarargs was
  redundant-in-final-class too; removed.)
- Registry used `Crc32Sink::new` etc. as factories, but Factory.create
  takes (Map, FileContext) -- constructor references only worked for
  sinks whose single arg IS the map... which they're not; explicit
  lambdas instead.

### Verification

RealCorpusTest: five corpus blobs (png/mp3/ogg/wav/stl) -- our full
property set vs externally produced values: URNs from music.txt /
3DPrintingData.tef, `git hash-object`, python crc32/inet, md5sum, od.
All match; wav (127MB, deepest tree) included. `mvn test` offline
without fixtures: all 92 unit tests still pass, gated ones skip.

### Remaining

PNG comment/dimensions, JPEG/GIF/BMP dimensions, ID3v2; then a devlog
close-out pass.


