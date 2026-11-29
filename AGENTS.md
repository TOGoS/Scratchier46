# Agent instructions for Scratchier46-C15005

For general instructions
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

## This project

Structured document model + Org/Markdown/HTML parsers and emitters. See
[README.md](./README.md) for the design conventions; they were agreed with
the architect, so treat deviations as questions, not refactors.

Project-specific rules:

- **TDD.** Write the failing unit test first, then the implementation.
- **Pause for architect review** after each meaningful increment (a
  precursor class + its tests is a fine increment); don't barrel ahead to a
  full round-trip.
- Node data is plain PHP arrays; do not introduce per-node-type classes.
  Behavior lives in static helper classes (`Common_*`, `Doc_*`, ...).
- Keep the four source modules independent enough to extract later: `doc`
  knows nothing about `parser`/`emitter`; `common` knows nothing about docs.
- Streaming discipline: invokable stages, downstream stored at construction,
  `null` end-of-input forwarded exactly once after flushing buffers (see
  push-sinks.md).
- Do not push to remotes; the architect pushes.
- **Naming: encode the role, not the concrete type.** Names like
  `$sourceRef` ("the *name* of the source — the source itself would be a
  blob") and `$downstreamSink` communicate what a value is *for*, which no
  type declaration reveals: a string in the role "SQL fragment" and a string
  in the role "literal to be escaped" are completely different things that
  happen to share a PHP type -- that confusion is where injection bugs come
  from. Conversely `$itemsArray` is silly: the container type is obvious
  from static typing or the interpreter, and says nothing about role.
- **Naming casing:** method/property/variable names are lowerCamelCase with
  acronyms folded as words (`xmlHttpRequest`, `eofCount`, `testCrLfSplit...`);
  type names are UpperCamelCase keeping acronym uppercase
  (`S46_C15005_TOGETLTSVParser`-style, like `XMLHTTPRequest`). The agent's
  model doesn't "see" casing naturally — self-review diffs for this, and
  expect occasional cleanup commits.

## Build

    make            # lint + test (simpler-test via init-test-environment.php)
