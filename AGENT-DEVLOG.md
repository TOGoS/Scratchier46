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

## Notes

- Next commits: simple digests/checksums (crc32, RFC 1071 internet
  checksum, sha1/md5, first/last 16, shebang/#format sniff, and the
  x-git-object blob hash -- the last needs the pre-stat'ed size, which
  is why `FileContext` exists); then PNG/JPEG/GIF/BMP sinks with the
  Makefile-driven TJFetcher fixture pipeline (`fixtures/downloaded/`,
  skip-if-absent); then ID3v2. `scripts/demo.sh` comes once there are
  enough extractors to be worth demoing.
