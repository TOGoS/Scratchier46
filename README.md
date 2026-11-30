# Scratchier46-C15005: Structured Document Library (Org/Markdown/TEF)

A PHP library representing structured documents in a common in-memory
format, with parsers that ingest `.org`, `.md`, and `.tef`, and emitters
that write those three back out — plus `.html` and JSON tree transport.
(The HTML parser is the remaining named gap; HTML emission exists.)

Round-tripping aims to preserve *meaning* rather than bytes; re-emitting a
document we generated should be stable (parse → emit → parse is a fixpoint).

## Module layout

Each source module is a separate autoload "namespace root" so it can be
extracted into its own project later with minimal surgery:

| Module    | Source              | Tests               | Prefix                 |
|-----------|---------------------|---------------------|------------------------|
| common    | `src/common/php`    | `src/common-test`   | `TOGoS_TS1009_Common_`   |
| parser    | `src/parser/php`    | `src/parser-test`   | `TOGoS_TS1009_Parser_`   |
| emitter   | `src/emitter/php`   | `src/emitter-test`  | `TOGoS_TS1009_Emitter_`  |

`parser` and `emitter` reference only `common` and never each other;
composition happens in the caller. There is deliberately no facade module
or format registry — one obvious way to do each thing (the architect's
call, 2026-11-29; an earlier `pipeline` facade was removed).

## Design conventions (agreed with the architect)

- **Arrays for data, objects for components with behavior.** A document node
  is a JSON-serializable PHP array (a "JSO"), following the
  `classRef` convention used across TOGVM/EarthIT code.
- `classRef` carries the node's type as a full tag URI in the
  `tag:nuke24.net,2026-11:s46c15005:` space; understood properties live as
  sibling keys (e.g. `children`); markup attributes found in input live in an
  `xmlAttrs` map verbatim.
- Key shape for both element names and `xmlAttrs` keys:
  `namespace + " " + localName`, with `-` standing for "not in a namespace"
  (so a plain HTML5 `<p>` is `- p`).
- Text is always an explicit node, never a bare string (may gain
  string-shorthand sugar later; same stance as IDB refs).
- Unknown markup becomes a Generic node of the *same shape* as understood
  nodes — no structural difference between what we parse and what we merely
  carry.
- Source provenance: every node carries a `sourceLocation` array
  `{source, startByte, startLine, startCol, endByte, endLine, endCol}`,
  zero-based with nulls for unknown dimensions; `Common_SourceLocation`
  holds the behavior, including parse/render of the TOGETLTSV location
  grammar (`L5C2` 1-based, `l4c1` 0-based, `b10...b23` byte spans,
  `-` = none; mirrors S0036's `Location.java`).
- Pipelines follow the push-sink pattern
  (`/home/tog/docs/TSoft40/2026/ai-coding/push-sinks.md`): invokable stages,
  `null` = end-of-input exactly once, input arrives as `Nife_Blob`s.
- The "mountain top" representation is the nested tree; the stage just below
  emits the isomorphic `Open / Open+Close / Close` event stream for sinks that
  cannot afford a full document.
- Node vocabulary lives in `vocab/c15005.tef` (TEF, the format S0036
  parses). Entry-type identifiers are kebab-case there (`=node-type`);
  canonical URIs use the PascalCase translation of the term:
  `tag:nuke24.net,2026-11:s46c15005:NodeType:Document`, attributes
  `...:s46c15005:Attr:<name>`. The TEF file owns the mapping.

## Public API

Everything a consumer needs is static; no objects to construct, and no
PHP namespaces (flat `TOGoS_TS1009_Module_Class` prefix names, PSR-0
autoloaded per module). The entry points, in brief:

- `TOGoS_TS1009_Parser_Org::parse($text, $ref)` / `::parseBlob($nifeBlob, $ref)`
- `TOGoS_TS1009_Parser_Markdown::parse($text, $ref)` (same pair on both)
- `TOGoS_TS1009_Parser_TEF::parse($text, $ref)` / `::parseBlob($nifeBlob, $ref)` — TEF v0.3.0 structure
- `TOGoS_TS1009_Parser_OrgTransform::associate($tree)` — the semantic pass
- `TOGoS_TS1009_Emitter_Org::emit($tree)` / `Emitter_Markdown::emit` / `Emitter_HTML::emit` / `Emitter_TEF::emit` → string
- `TOGoS_TS1009_Common_JSON::blob($tree)` / `::parse($jsonStringOrBlob)`
- `TOGoS_TS1009_Common_Diagnostics::collect($tree)` / `::summarize($warnings)`
- `TOGoS_TS1009_Common_Nodetypes` — classRef + flavor constants, `isInline()`

**Trees.** A document is a plain PHP array node (`classRef`, bare
properties, `children`), identical after JSON transport; `$ref` is merely
the name/URI stamped into every `sourceLocation`. The full node-type and
property vocabulary is `vocab/c15005.tef`.

```php
$tree = TOGoS_TS1009_Parser_Org::parse( file_get_contents( $path ), $path );
// nodes are arrays: $tree['classRef'], $tree['children'], plus per-type
// properties (e.g. Items carry 'marker' and optionally 'checkbox')
```

**Composition** is one-liners the caller writes, not wrappers the library
hides — the org tree is the hub, and JSON is its lossless transport
(`org → json → md == org → md`, so trees survive cross-process pipelines):

```php
$md  = TOGoS_TS1009_Emitter_Markdown::emit( TOGoS_TS1009_Parser_Org::parse( $orgText, $ref ) );
$html = TOGoS_TS1009_Emitter_HTML::emit(
	TOGoS_TS1009_Parser_OrgTransform::associate( TOGoS_TS1009_Parser_Org::parse( $orgText, $ref ) ) );
$canonical = TOGoS_TS1009_Emitter_Org::emit( TOGoS_TS1009_Parser_Org::parse( $orgText, $ref ) );
// (same-format no-op = canonicalizing projection; idempotent thereafter)
```

TEF files split into entries structurally; org bodies feed the org parser:

```php
foreach( TOGoS_TS1009_Parser_TEF::parse( $tefText, $path )['children'] as $entry ) {
	// $entry: type/id/scope + TEFHeader/Comment children ...
	foreach( $entry['children'] as $child ) {
		if( ( $child['classRef'] ?? '' ) === TOGoS_TS1009_Common_Nodetypes::TEF_CONTENT ) {
			$org = TOGoS_TS1009_Parser_Org::parse( $child['text'], $path.'#'.( $entry['id'] ?? 'file' ) );
		}
	}
}
```

**Guarantees.** `parse -> emit -> parse` is a fixpoint for the formats
tested here; emitting is byte-stable; canonical sources re-emit
byte-identically (accepting only the documented canonicalizations: `~code~`,
`[[url]]` self-labels, blank-line block separation, drawer delimiter
indenting). Meaning is preserved, not layout.

**Warnings.** Malformed-but-recoverable input never fails the parse and
never drops content; it demotes to verbatim prose and leaves a Warning
node. Decide policy downstream:

```php
$warnings = TOGoS_TS1009_Common_Diagnostics::collect( $tree );
if( $warnings ) error_log( TOGoS_TS1009_Common_Diagnostics::summarize( $warnings ) );
// or refuse such input entirely — the escalation policy is one line in the caller:
if( $warnings ) throw new RuntimeException( 'refusing input with parse warnings' );
```

**Location display.** `TOGoS_TS1009_Common_SourceLocation::toString( $loc )`
renders `L5C2...L5C9` / `b10...b20` / `-` (the S0036 TOGETLTSV location
grammar); `fromString()` parses it back.

## Status

Org and markdown round-trip through the common array-node model (parse →
emit → parse is tested as a fixpoint, and an in-repo fixture plus a
real-world 1.2 MB log verify source fidelity), and trees emit as JSON or
HTML. Org parsing covers headlines, sections, paragraphs, lists, inline
markup, pipe tables (column-group separators preserved), `#+` directives,
hard line breaks (line-final `\` → LineBreak node), `#+begin_X…#+end_X`
literals, `:PROPERTIES:` drawers (as Metadata/Property nodes, delimiter
spelling verbatim), ordered items (`1.`/`1)` markers preserved), task
checkboxes (`[ ]`/`[x]`/`[X]`/`[-]` → Item `checkbox`), horizontal rules,
and comments; `Parser_OrgTransform::associate` is the opt-in semantic pass
that attaches affiliated keywords to their elements and wraps
file-keyword preambles in Metadata nodes. Recoverable malformed input
(bogus drawer lines, unclosed blocks) demotes to verbatim prose and leaves
a Warning annotation node — invisible in org/md text, visible in html,
reportable or escalatable via `Common_Diagnostics`. TEF v0.3.0 files
(`.tef`) parse to `TEFEntry`/`TEFHeader`/`TEFContent` trees — as a *data*
language, TEF round-trips target spec-useful **values** (split headers,
boundary rules, escapes), not byte-identical re-emission of arbitrary
input: irregular formatting (demoted content, compact headers, space
continuation) normalizes on first emit, with a one-shot Warning naming
it; emitted text is then byte-stable.
entry bodies (`TEFContent.text`) are the expected feed for the org parser,
which round-trips all 4046 ProjectNotes2 entry bodies it produces.
Remaining gaps: the HTML parser,
tables inside markdown beyond the org syntax, named (non-properties)
drawers, and knowingly-skipped features with zero ProjectNotes2 usage
(setext headings, footnotes, indented code, angle-bracket autolinks).
`vocab/c15005.tef` defines the node vocabulary; `AGENT-DEVLOG.md` carries
the running agent notes.

## Development

    make            # lint + test
    composer install
