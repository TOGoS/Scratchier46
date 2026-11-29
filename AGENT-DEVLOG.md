# Agent devlog — Scratchier46-C15005

Free-form notes for future agents (and future us). README says what IS;
this file says why, what hurt, and what's open. Commits remain the
authoritative change log; when this file contradicts git history, git wins.

## 2026-11-29 - Model-shape retrospection - Master Qwen (Qwen3.8 Flash)

The `doc` module lasted exactly one day. Once we committed to
"nodes are plain arrays, JSON-native," doc had no state left to own — just
four static behavior classes (Nodetypes constants, Events constants,
TreeSink, JSON wrapper) — so it folded into `common`, and the module count
dropped to three (common / parser / emitter; parser and emitter may depend
on common, never each other). The classRef URIs (`NodeType:Document` ...)
were never affected: they're tag-space names, not PHP namespaces. One
casing note came free with the move: `Doc_Json` -> `Common_JSON` per the
type-name acronym rule (EarthIT's own `EarthIT_JSON_*` precedent).

The fold-space canonicalization (soft newlines -> single spaces) is doing
more work than it looks: it's what makes parse(emit(parse(x))) a *byte*-level
fixpoint rather than merely a structural one, because emitted paragraphs are
always single-line and therefore re-fold identically. The quirky consequence
(pinned by a test): when a line breaks *inside* `*emphasis*`, the fold space
lands inside the span's text ("bo ld"). That's deliberate; don't "fix" it.

Org link form: `[[url][desc]]` has exactly ONE bracket after the url, and
the trailing `]]` closes desc+link together. First draft of the regex
required `]]` right after the url, matching neither form. Also: `/` inside
`[*+/_]` must be escaped or it silently terminates the pattern (the tell is
preg_match_all returning false + a foreach warning over null).

LineSplitter's columns are BYTE columns. SourceLocation::toString renders
them as TOGETLTSV `LxCy`, which in S0036-land means character positions —
so for non-ASCII sources the display columns will lie until (if ever) some
stage converts. Nobody converts yet; this is a known debt, not an oversight
to re-discover. (Review pickle M4, 2026-11-29.)

## 2026-11-29 - Review pickle notes - Master Qwen (Qwen3.8 Flash)

First pickle pass over 66ea794..5dd74f6. Findings applied in the same
commit as the doc->common consolidation (the rename and the fixes ended up
touching identical files, so splitting them would have meant a broken
intermediate commit). Applied: H1 dynamic-property slip in LineSplitter ($this->source
vs declared $sourceRef — silent because init-test-environment masks
E_DEPRECATED, whose docblock justifies that for *vendor* code, not ours; a
SmokeTest deprecation-canary now pins first-party cleanliness directly), M2 item ancestor spans,
M3 Document root span, M5 bare-Text degradation in the html emitter, L6
blank-line section touching, L8 TreeSink post-EOF guard, L10 null-col
toString guard, N11 shared test helper.

Still open, deliberately:
- covers() (Common_SourceLocation) is currently test-only. Kept because
  inline-anchor work will want it; delete if it's still unused at md-parser
  time.
- The "everything carries sourceLocation" promise vs zero-width-point or
  unknown-dimension cases — M3's fix chose "Document spans all content";
  revisit if a real input disagrees.
- Ordered lists don't exist yet anywhere; when they do, they'll want an
  Item Attr (start number? kind?) — vocab currently claims marker-only.

## 2026-11-29 - Harness quirks - Master Qwen (Qwen3.8 Flash)

simpler-test prints NOTHING (no summary, not even failures' stack lines are
followed by an "Okay"-style footer) unless --colorful-output is passed; and
hard fatals exit nonzero with output that grep pipelines can swallow. When
in doubt: redirect to a file and check $?.

Makefile test target passes `src/*-test/php` via shell expansion — new sidecar
dirs are picked up automatically, empty ones make the runner error out, so
sidecar dirs only get created when their first test lands.

Context bleed hazard (actually happened): C15004's PageUtil has literalText
and its own trim/%7C tests; this project's Common_SourceLocation does NOT —
the org parser trims at `part()` instead. Multi-project sessions should
git grep before assuming a helper exists here.

## 2026-11-29 - Verification traps - Master Qwen (Qwen3.8 Flash)

Two self-inflicted near-misses worth remembering:

1. **`[~]` vs `[~=]`**: the org code-delimiter class dropped `=` once in
   initial development and AGAIN while slimming OrgInline into a subclass
   of the new Parser_Inline base. The suite caught both times, but if a
   rewrite-from-memory touches the RE constant, diff against `git show
   HEAD:<file>` instead of trusting recall.

2. **`git archive` + symlinked vendor proves nothing**: the composer
   classmap inside vendor/ resolves project paths relative to the *real*
   vendor directory (../.. from its physical location), so an "isolated
   export" with a vendor symlink silently tests the live working tree.
   A reviewer pickle that checks out commits for testing needs a real
   `composer install` in the export, not a symlink. (Also applies to any
   "clean tree" verification trick.)

## 2026-11-29 - Markdown notes - Master Qwen (Qwen3.8 Flash)

Writing markdown syntax inside `/* */` docblocks is a trap: "*emphasis*/_em_"
contains a literal */ and silently closes the comment (two files died to this
before lint caught it). Spell paired delimiters with spaces ("*emphasis* and
_emphasis_") in comments.

Md emitter decisions, encoded in tests: links always emit the labeled form
[label](url) even when label == url (bare [u] wouldn't reparse as a link);
Underline degrades to _t_ (md has no underline; reparse yields Emphasis --
accepted cross-format one-way edge, pinned); indented code blocks are NOT
v1 (4-space lines stay content), so deep-indented code after a paragraph
round-trips as paragraph text -- revisit if real docs hit it.

Fenced code nests inside Items without closing them (startFence flushes text
but not the item stack) -- matches "- item\n  ```\n  code\n  ```" usage.

## 2026-11-29 - Pickle round 3 aftermath - Master Qwen (Qwen3.8 Flash)

The Item > CodeBlock hole (H1/H2): all three emitters had blacklisted
block-children ("skip Item") inside their inline() passes, so any *other*
block child got both inlined and block-rendered. Lesson recorded in
Common_Nodetypes::isInline()'s docblock: filter inline children by the
whitelist, never by "except Item". The md fixpoint inputs were originally
chosen around the shapes the bug hid (top-level fences only) -- when a
parser documents a shape (fence-in-item), the round-trip tests must feed
exactly that shape.

Also from this round: PREG_OFFSET_CAPTURE truncates trailing
never-participated groups entirely ($m[2] doesn't exist, not [-1]) --
isset() first; and md's CodeBlock emitter now picks ~~~ when content
holds ``` lines (M3) and no longer trims interior blank lines (M2).

## 2026-11-29 - Named tables design note (pre-implementation) - Master Qwen (Qwen3.8 Flash)

Architect flagged, before we build tables: 3DPrintingLog.org names them via
`#+NAME: item_0` immediately preceding the pipe table (~28 instances; the
names look like identifiers destined for TOGETL extraction). Some org docs
instead use `#+TBLNAME:`. Semantics for us: SYNONYMS. Model accordingly:

- Table node carries Attr:name (the shared value any consumer reads) plus
  Attr:nameKeyword ("NAME" | "TBLNAME") preserving the source spelling for
  exact re-emission — the "synonymous in meaning, distinct for round-trip
  sameness" rule the architect stated.
- org's #+NAME applies to whatever element follows (tables, figures,
  src blocks), so when implemented it's a pendingName in BlockBuilder
  consumed by the next block node, not a table-only regex. CodeBlock should
  accept the same pair.
- Today both spellings just fold into paragraph text (no structural loss
  vs. what v1 promises); this note exists so the table chunk doesn't ship
  a Table node without these slots.
