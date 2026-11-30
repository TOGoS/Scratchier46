# Scratchier46-C15005: Structured Document Library (Org/Markdown/HTML)

A PHP library representing structured documents in a common in-memory
format, with parsers that ingest `.org`, `.md`, and `.html`, and emitters
that write those three formats back out.

Round-tripping aims to preserve *meaning* rather than bytes; re-emitting a
document we generated should be stable (parse → emit → parse is a fixpoint).

## Module layout

Each source module is a separate autoload "namespace root" so it can be
extracted into its own project later with minimal surgery:

| Module    | Source              | Tests               | Prefix                 |
|-----------|---------------------|---------------------|------------------------|
| common    | `src/common/php`    | `src/common-test`   | `S46_C15005_Common_`   |
| parser    | `src/parser/php`    | `src/parser-test`   | `S46_C15005_Parser_`   |
| emitter   | `src/emitter/php`   | `src/emitter-test`  | `S46_C15005_Emitter_`  |
| pipeline  | `src/pipeline/php`  | `src/pipeline-test` | `S46_C15005_Pipeline_` |

`pipeline` is the only module allowed to know both parsers and emitters;
parser and emitter reference only common (and never each other).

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
PHP namespaces (flat `S46_C15005_Module_Class` prefix names, PSR-0
autoloaded per module). The entry points, in brief:

- `S46_C15005_Parser_Org::parse($text, $ref)` / `::parseBlob($nifeBlob, $ref)`
- `S46_C15005_Parser_Md::parse($text, $ref)` (same pair on both)
- `S46_C15005_Parser_OrgTransform::associate($tree)` — the semantic pass
- `S46_C15005_Emitter_Org::emit($tree)` / `Emitter_Md::emit` / `Emitter_Html::emit` → string
- `S46_C15005_Common_JSON::blob($tree)` / `::parse($jsonStringOrBlob)`
- `S46_C15005_Common_Diagnostics::collect($tree)` / `::summarize($warnings)`
- `S46_C15005_Common_Nodetypes` — classRef + flavor constants, `isInline()`
- `S46_C15005_Pipeline_Pipeline` — the format-to-format facade (below)

**Trees.** A document is a plain PHP array node (`classRef`, bare
properties, `children`), identical after JSON transport; `$ref` is merely
the name/URI stamped into every `sourceLocation`. The full node-type and
property vocabulary is `vocab/c15005.tef`.

```php
$tree = S46_C15005_Parser_Org::parse( file_get_contents( $path ), $path );
// nodes are arrays: $tree['classRef'], $tree['children'], plus per-type
// properties (e.g. Items carry 'marker' and optionally 'checkbox')
```

**The pipeline facade** composes parse(+transform)+emit for registered
formats (`org`, `md`, `html` — emit-only until the HTML parser lands;
`json` is the lossless tree transport, so `org -> json -> md == org -> md`):

```php
$md = S46_C15005_Pipeline_Pipeline::convert( $blob, $ref, 'org', 'md' );
S46_C15005_Pipeline_Pipeline::convertPath( 'in.org', 'out.html' ); // extension-guessed
$tree  = S46_C15005_Pipeline_Pipeline::tree( $blob, $ref, 'org' ); // parsed + associated
$text  = S46_C15005_Pipeline_Pipeline::text( $tree, 'html' );     // render a tree
$chain = S46_C15005_Pipeline_Pipeline::blob( $blob, $ref, 'md', 'html' ); // lazy Nife_Blob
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
$warnings = S46_C15005_Common_Diagnostics::collect( $tree );
if( $warnings ) error_log( S46_C15005_Common_Diagnostics::summarize( $warnings ) );
// or refuse such input entirely:
$html = S46_C15005_Pipeline_Pipeline::convertStrict( $blob, $ref, 'org', 'html' ); // throws
```

**Location display.** `S46_C15005_Common_SourceLocation::toString( $loc )`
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
and comments; `Parser_OrgTransform::associate` (applied
by the pipeline) attaches affiliated keywords to their elements and wraps
file-keyword preambles in Metadata nodes. Recoverable malformed input
(bogus drawer lines, unclosed blocks) demotes to verbatim prose and leaves
a Warning annotation node — invisible in org/md text, visible in html,
escalatable via `Pipeline::convertStrict`. Remaining gaps: the HTML parser,
tables inside markdown beyond the org syntax, named (non-properties)
drawers, and knowingly-skipped features with zero ProjectNotes2 usage
(setext headings, footnotes, indented code, angle-bracket autolinks).
A TEF parser (structure only; bodies feed the org parser) is the next
planned format.
`vocab/c15005.tef` defines the node vocabulary; `AGENT-DEVLOG.md` carries
the running agent notes.

## Development

    make            # lint + test
    composer install
