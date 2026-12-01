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

## 2026-12-01T14 - Format extractors: PNG, rasters, ID3v2 - Spiker Qwen (Qwen3.8 Flash)

Registry now: bitprint, sha1, md5, gitobject, crc32, inetChecksum,
first16, last16, formatLine, png, imageDimensions, id3v2.

### PngSink

Chunk-walking FSM (SIG/LEN/TYPE/BODY/DISCARD); IDAT and oversized text
chunks skipped by byte count without buffering; IHDR -> imageFormat/
width/height; tEXt/zTXt/iTXt -> pngText.<keyword> (+ pngComment for
"Comment"); zTXt/iTXt inflate capped at 4x TEXT_CHUNK_CAP with a
zip-bomb-ish guard. Chunk CRCs deliberately not verified (we derive,
not validate). Truncated tail chunk contributes nothing; earlier
results survive.

### ImageDimensionsSink

GIF87a/89a and BMP (core 16-bit dims when dibSize==12, 32-bit when
>=40, nothing for unknown dib sizes) from a 26-byte head buffer with
early give-up; JPEG via a mode FSM -- FIND/CODE/LEN/SKIP/SOF -- that
consumes 0xFF literally inside collected fields (a width like 0xFFF0
can't be mistaken for a marker) and gives up on malformed segment
lengths. PNG deliberately ignored here (PngSink owns it).

### Id3v2Sink

v2.2 (3-byte ids/sizes), v2.3, v2.4 (synchsafe). Whole-tag
unsynchronisation as a global de-stuff filter (dropped stuffed zeros
still count against declared tag/frame sizes); v2.4 per-frame unsync
and data-length-indicator; extended headers skipped (v2.3 size
excludes itself, v2.4's includes -- handled asymmetrically).
Encrypted/compressed/grouping frames skipped; text frames > 64 KiB
skipped; APIC-sized binary blobs counted past without storing. Keys
id3v2.<FRAME> plus id3.{title,artist,album,genre,track,year} aliases
(v2.2 and v2.3/4 id spellings mapped; TDRC counts as year).

### Verification

- 12 Id3v2Sink synthetic tests incl. both unsync flavours, DLI, v2.2,
  padding stop, truncation, byte-at-a-time parity; 12 Png tests incl.
  real-CRC synthetic PNGs, huge IDAT skip, over-cap text skip; 13
  raster tests incl. FF-in-SOF-width and fill-byte runs.
- New fixture TOGoS-Phangheiser_2021.0.7.mp3 (fifth via TJFetcher,
  verified) carries a genuine ID3v2.4 tag; a python cross-parse agreed
  on all five frames, and Mulker_9 (ID3v1-tail-only) correctly yields
  no id3 keys -- pinned in RealCorpusTest as a no-false-positive guard.
- 129 tests green.
  (Correction 2026-12-01T14:35 - the commit message for 810154a says
  "130 tests"; actual count is 129. Not amending per the no-rewrite rule.)

### Wrong turns kept

- First Id3v2Sink draft put de-stuffing in bodyByte AND a global
  filter (double-drop bug) and guessed frame-flag bits wrong (used
  0x01 for v2.4 encryption; it's byte2: 0x8000 compress, 0x4000
  encrypt, 0x2000 grouping; v2.3 uses low-byte bits 0x00E0). Rewritten
  with one filter in step().
- A malformed edit inserted a bogus import (`sick_placeholder.NOPE`)
  and ate the ImageDimensionsSink import; caught at compile.
- Test vector dibSize "unknown 99" was actually >=40 (valid!) -- the
  sink was right, the vector changed to 8.
- First PNG draft's skip path forgot the 4-byte CRC trailer; fixed by
  discarding chunkLen+4.

### Remaining ideas

ID3v1 (trailing 128 bytes -- same 128-byte ring as last16 could feed
it), Vorbis comments for ogg/flac, RIFF INFO, PDF outline/title,
STL solid-name header, maybe FLAC picture presence. Demo script now
includes an mp3 with real tags.

## 2026-12-01T14 - SFV: it IS CRC-32, plus the signed-decimal face - Spiker Qwen (Qwen3.8 Flash)

Architect asked for "whatever hash sfv (a la QuickSFV) uses, unless
it happens to be one we already have (but I suspect it's a different
thing)". Verdict: same CRC-32 after all (IEEE 802.3 polynomial;
Wikipedia's SFV article and QuickSFV's own docs agree), so the
`crc32` property -- lowercase hex -- already matches a normal QuickSFV
.sfv line byte for byte ("123456789" -> cbf43926, pinned against
python zlib).

The genuinely new part is representation: some SFV writers emit the
value as signed 32-bit decimal, which is what you need for diffing
against those files in the wild. Crc32Sink gained (key, renderer)
factories and a `sfv` registry entry for the signed-decimal rendering
(p1011.png: crc32 `e608fb7a` == sfv `-435618950`). Same digest, two
textual faces -- the "property => text representation" design idea
exercised for real, and a rehearsal for the packed-octet future.

### Wrong turns kept

- First sfv test asserted the high-bit-clear branch on a CRC value I
  guessed ("0x6df4abd5? no --") and an assertTrue on luck; replaced
  with two python-confirmed known answers (558161692, -1081835450).
- My devlog edit for this entry anchored on "## Notes" and matched
  *inside* "### Notes" (substring), dropping an H2 in the middle of
  the T13 addendum; moved to a proper dated entry at the end.

132 tests green.

## 2026-12-01T14 - Representation-suffixed keys + combined dimensions - Spiker Qwen (Qwen3.8 Flash)

Architect-requested output changes:

- width/height merged: `imageDimensions` = `"<w>px,<h>px"` (self-
  describing units, one key per file).
- Encoding suffixes on keys: URI/URN-shaped -> `Uri`/`Urn`
  (`bitprintUrn`, `sha1Urn`, `gitObjectUri`), hex renderings -> `Hex`
  (`md5Hex`, `crc32Hex`, `inetChecksumHex`, `first16Hex`,
  `last16Hex`), literals unadorned (`shebang`, `sfv`, `pngComment`,
  `id3.*`, ...).

### Judgment call for review

The rule said "append `Uri`" but the example said `bitprintUrn`. I
followed the example's spirit -- use the encoding-natural suffix:
`urn:`-prefixed values get `Urn`, the `x-git-object:` URI-scheme value
gets `Uri`. One edit renames all if `Uri`-everywhere is preferred.

Registry *entry* (CLI) names deliberately unchanged (`--extractors=
bitprint,crc32` still typeable); only output keys gained suffixes. The
split (selector name vs property name) is now visible in
`Extractors.ALL` where e.g. entry "crc32" writes key "crc32Hex".

### Wrong turns kept

- The Crc32Sink refactor double-defined `crc32Hex` (insertion next to
  the original factory instead of replacing it) -- compile error
  caught it.
- My sed pass over test files renamed factory *arguments* in
  DigestSinkTest-style explicit-key tests too -- harmless (those
  tests own their keys) but it meant the failures were only in
  Crc32SinkTest, where the `of()` helper's key argument drifted from
  what the sink actually wrote.
- A hurried PngSinkTest edit anchored on the wrong test method and
  left a nonsense ternary assertion line; removed next breath.
- My own devlog `## Notes` anchor lesson from earlier repeated:
  substring-match risk when heading levels differ by one `#`.

132 tests green after the rename sweep.

## 2026-12-01T17 - Library-shaped core: Grokker, predicate URIs, typed results - Spiker Qwen (Qwen3.8 Flash)

The design conversation (architect + me) landed on a new result model;
this entry records the final shape and the traps hit implementing it.

### What changed

- `grok/` package: `Grokker` =
  `(ScanContext, Consumer<GrokResult<?>>) -> ByteSink`, closed under
  composition via `Grokkers.all`; `Scan.grok(in, ctx, grokker)` is THE
  entry point (grokFile is path -> (stream, ctx) construction, not a
  second front door -- architect: "no facades"). `ScanContext
  {sourceUri, size}` replaces FileContext (whose path field no sink
  ever used).
- `GrokResultKey<V>`: predicate URIs in
  `tag:nuke24.net,2026-12:s46.c15007.` (dated-tag naming per TSoft40),
  type-token'd; `key.result(value)` throws on runtime type mismatch,
  correctly-typed misuse doesn't compile. Dynamic keys (pngText.*,
  id3v2.*) are minted by sinks -- this is what the enum-based sketch
  couldn't do.
- `GrokResults` bag: LinkedHashMap-backed, Consumer-compatible,
  duplicate predicate = throw.
- `output/JsonRenderer`: the ONLY place wire names exist. Table of
  (predicate, |encoding, encoder); crc32 fans to `|hex` +
  `|signedDecimal` (retires the two-factories Crc32Sink hack AND the
  `sfv` registry entry -- one value, two spellings); id3 friendly
  aliases + pngComment alias are fan-outs here, not pushes; sink-order
  accidents replaced by table order, then dynamic families.
- Digest values are raw bytes end-to-end; BitprintScheme/SHA1Scheme
  demoted from sink constructor args to renderer table entries;
  DigestSink lost its renderer parameter entirely. This is the packed-
  octet door, now actually open.

### Traps hit

- **DEAD-before-flush**: folding results internally and flushing on
  EOF interacts with early-`state == DEAD` guards: an ID3 tag whose
  last frame exactly consumes the declared tag size sets DEAD in
  finishFrame(), then `accept(empty)` returned at the DEAD guard and
  the flush never ran -- every ID3 test went null. Fix: EOF branch
  (flush) checked BEFORE the DEAD guard, in both Id3v2Sink and PngSink
  (which had the same latent shape; its old eager-put code masked it).
  General lesson: when sinks defer emission to EOF, DEAD is not a
  reason to skip the emission.
- A sed-style test transformation chained `.isEmpty());` ->
  `.asMap().isEmpty());` across whole files and silently rewrote a
  few assertions it never meant to touch; caught by reading the two
  stragglers' lines (`r.get(...)`) rather than trusting the sweep.
  Bulk text surgery over generated test edits needs an eyeball pass.
- The friendly-alias assertions sed'd INTO the sink tests
  (id3Friendly(...)) asserted renderer behavior at the sink level --
  inverted expectations; the sink tests now check `id3v2.TIT2`
  presence/absence, and aliases belong to JsonRendererTest. There they
  are, green: 150 tests.
- ScanTest carried over a `0xcbf4326`-style check value for the wrong
  input ("123456789" vs "Hello, world!") -- recomputed from python
  rather than my memory, twice, because the first replaceAll matched
  only one of the two copies (different variable names).

### Decisions (architect's, recorded)

- Predicate URIs over key-enum; `URN < URI < ref` connotation ladder
  justifies `|urn` on the bitprint/sha1 renderings.
- Duplicate predicate push: throw, "for implementation simplicity, not
  on principle".
- Dimensions: width+height always travel together => one GrokResult,
  self-describing "128px,128px" string, no |encoding needed.
- Presentation may throw on type disagreements (Map handed to a
  byte[]-expecting encoder); unknown predicates with String values
  render under their own URI (self-describing names pay rent); unknown
  typed predicates throw.

### Post-cooking consistency tweaks

- `select()` now dedupes repeated names and follows request order
  (registry-order doc was a lie); output ordering is the renderer's
  table anyway.
- README/AGENTS.md rewritten around the predicate model; `make demo`
  shows full predicate-URI lines.

### Correction 2026-12-01T17:30 - colons, not dots, in predicate components

The first cut spelled predicates `tag:nuke24.net,2026-12:s46.c15007.bitprint`
/ `...pngText.Author` -- dots INSIDE a tag obscure which parts are the
path components, contradicting TSoft40's "colons as path separator"
convention for exactly this shape. Architect nudge; now
`tag:nuke24.net,2026-12:s46:c15007:bitprint` and `...:pngText:Author`
(the final component being the dynamic one, cleanly). NS constant
gained the trailing colon; JsonRenderer's family-prefix matching, docs
and tests all swept to colons (151 tests green; wire format changed
accordingly, no golden-file constraint per architect). Ordering note
for any such sweep: `pngText.`/`id3v2.`/`id3.` are mutually
non-substring here, so order is free -- but check that, don't assume,
since a naive `s/id3\./.../` would eat `id3.` inside any future key
that starts `id3` and contains a dot.







### Addendum 2026-12-01T17:55 - GIMP comment fixtures pinned

Architect asked "does bitprint X have an embedded comment?" -- it
didn't (chunk-dump cross-checked); bitprint Y did, a tEXt Comment
authored in GIMP, which the scanner extracted verbatim -- including
the delightful self-referential content about clankers building
TOGETL tooling. Both pinned as fixtures `gimp-comment.png` (positive
control for pngText:Comment + the pngComment alias) and
`plain-control.png` (negative control: format predicates present, text
predicates absent, so no phantom aliases). Comment byte-count sanity:
tEXt len 154 = "Comment" + NUL + 146 bytes of prose. 153 tests green.
