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

## Status

Org and markdown round-trip through the common array-node model (parse →
emit → parse is tested as a fixpoint, and an in-repo fixture plus a
real-world 1.2 MB log verify source fidelity), and trees emit as JSON or
HTML. Org parsing covers headlines, sections, paragraphs, lists, inline
markup, pipe tables (column-group separators preserved), `#+` directives,
hard line breaks (line-final `\` → LineBreak node), `#+begin_X…#+end_X`
literals, `:PROPERTIES:` drawers (as Metadata/Property nodes, delimiter
spelling verbatim), and comments; `Parser_OrgTransform::associate` (applied
by the pipeline) attaches affiliated keywords to their elements and wraps
file-keyword preambles in Metadata nodes. Recoverable malformed input
(bogus drawer lines, unclosed blocks) demotes to verbatim prose and leaves
a Warning annotation node — invisible in org/md text, visible in html,
escalatable via `Pipeline::convertStrict`. Remaining gaps: the HTML parser,
tables inside markdown beyond the org syntax, and named (non-properties)
drawers.
`vocab/c15005.tef` defines the node vocabulary; `AGENT-DEVLOG.md` carries
the running agent notes.

## Development

    make            # lint + test
    composer install
