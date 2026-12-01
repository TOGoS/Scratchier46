# Agent instructions for Scratchier46-C15007

For general instructions:
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

Read java-style-guide.md before writing code here; tabs for indent,
`public @Override` cuddling, and the usual TOGoS camel-case conventions
are all in play.

## Project shape

- Java 8 (target; builds with `--release 8` on modern JDKs), Maven.
- Push-sink stream processing (TSoft40 `2026/ai-coding/push-sinks.md`);
  extractors are `Grokker`s -- functions `(ScanContext,
  Consumer<GrokResult<?>>) -> ByteSink` that push typed,
  predicate-URI-keyed results on end-of-input. Sinks stay
  `@FunctionalInterface`; composition is `Grokkers.all(...)`; the one
  entry point is `Scan.grok` (`Scan.grokFile` builds the context).
- Output naming/encoding is exclusively `output/JsonRenderer`'s job
  (predicate URIs + `|encoding` annotations). Sinks never spell out
  hex or URN strings; keep it that way.
- Tests: JUnit 3 (`junit.framework.TestCase`). Write the test first.
  Tests must not touch the network; tests needing real files go
  through the gated fixture mechanism (see below).

## Building and testing

- `mvn test` -- unit tests only (must stay green offline).
- `make fixtures` -- downloads bitprint-identified sample blobs into
  `fixtures/downloaded/` (gitignored) using the vendored TJFetcher,
  which verifies hashes on fetch.
- `make test` -- fixtures + tests; gated integration tests skip
  silently when fixtures are absent.
- `make demo` -- human-readable end-to-end run; see `scripts/demo.sh`.

## Fixtures

Sample files (images, audio, STLs, PDFs) are referenced by
`urn:bitprint:` in `scripts/fixtures.txt` and must never be committed.
Their expected derived values ARE committed, as test vectors.
When adding a fixture-based vector, note where it came from in a
comment (e.g. `music.txt`, `3DPrintingData.tef`).
