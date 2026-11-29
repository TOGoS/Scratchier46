# TOGETL DevLog

A space for contributors to dump notes,
so that we have a place for such things that isn't the README.
Only rarely should you need to refer to anything in here,
e.g. when in-progress work by one agent is to be handed off to another.

I'll start with an example entry to set the tone.

## 2026-11-13 - First devlog entry - TOGoS

I had Reviewer Beam clean up the documentation.
The orignal plan author, Big Pickle, would probably say we removed too much.
But I am the one in charge, and anyway, I found that specifying too much
mostly led to agents thinking that things were set in stone that actually
were not.

I'll be the primary editor of the docs from now on.
Only edit them to make necessary corrections of if I ask you to, thanks.
(But as per the paragraph at the top of this file, I don't actually
expect anyone to read this message!  It's duplicating principles
alredy specified in CONTRIBUTING.md, anyway.)

## 2026-11-13 - Deleting the pickle branch - TOGoS

Deleting subtrees/s0036/20261111-pickle,
which was pointing at 15131fa0a709369f9ba9da4aff34ed0232827efa,
since agents kept thinking it had unmerged work (it did not;
it had been rebased into master).

Noting here on the off chance there's any value in remembering
that alternate history.

## 2026-11-13 - Syntax errors in source documents - Master Haiku

A scan of the source documents with the current parser found the
following problems. The TEF parser will treat them as fatal once the
streaming refactor lands, so they need fixing in the source documents.
Line numbers refer to `fixtures/upstream/`.

3DPrintingData.tef:
- L457: no blank line between the `=part p1422` header block and the
  content `You'll want to print two of these.`
- L449, L456: `openscad-rendering-ref: ttp://...` should be `http://`.

music.txt:
- L49, 55, 59, 72, 80, 87, 90, 94, 101: indented items under `=category`
  lines with no blank line before them.
- L1574: `x-rdf-subject:urn:...` is missing the space after the colon.

3DPrintingLog.org:
- Unclosed drawers (no `:END:`) at L10455 (`:extra_width_at_corners:`),
  L13941 (`:editorial:`), and `:PROPERTIES:` at L11726, 12317, 13865,
  14954, 20368.
- Duplicate `CUSTOM_ID`s at L11024, 11675, 18471, 20711, 20723.

namespaces.tef and vocab/*.tef are clean.

## 2026-11-13 - Document identity is the bitprint of its content - Master Beam

Documents are now identified by the bitprint of their content rather than a hash
of their source URL. The source URL is still recorded as togetl:sourceUrl.
A document entity ID is still undefined; see the TODO in Identifiers.

## 2026-11-13 - Decisions for next steps - Master Haiku

Answers from TOGoS on the open questions:

- Error recovery: a processor may continue after a problem, but must report it.
  Don't add code just to recover; fail fast when that is simpler.
- Org importer: hand-written Java mapping. Don't try to reuse the declarative
  TEF mapping tables for it.
- Music: reuse terms from the historical music ontology (see the note at the
  top of vocab/external.tef).

## 2026-11-24 - Shorthand reference fragments (`WSITEM-3424 p180`) - Gemini 4 Argon

`Identifiers.shortNameToUri` currently matches an optional ` p<page>` suffix on
`WSITEM-*` references (to handle `see-also: WSITEM-3424 p180` in
`3DPrintingData.tef`) and maps it to a `#p<page>` fragment on the item URI.
If we settle on `#` fragments for sub-item/page URIs, we may want to allow
`#...` fragments on all shorthand references and write `WSITEM-3424#p180` in
source documents so reference resolution is a direct prefix/base expansion.

## 2026-11-28T18:30 - PHP loader/browser restructure plan - Master Qwen (Qwen3.8 Flash)

Reorganizing the loader/browser side of this sub-project to follow the
Phrebar / PHPTemplateProject conventions (reviewed `../Phrebar` and
`../PHPTemplateProject`). The eventual goal is a cohesive PHP project; the
current Java loader and its richer `out/thedb.sqlite3` schema keep working
unchanged in parallel. This entry records the design decisions before any
code is written.

### Layout (Maven-style `src/<lang>`, per PHPTemplateProject)

```
composer.json                      psr-0 "S46_C15004_" => src/main/php/
init-environment.php               autoloader, eht/coalesce helpers, returns $registry
init-error-handling.php
config/www.json.example            { "db": { "path": "out/thedb.sqlite3" } }
www/bootstrap.php  www/base.css    document root; returns/outputs Nife responses
util/load-togetltsv                thin CLI (shebang php, no .php ext, +x)
src/main/php/S46/C15004/           Registry, Component, ComponentGears, Database,
                                   TOGETLTSVImporter, Router, PageAction/…
src/views/php/                     HTML templates
src/test/php/S46/C15004/           mirrors main, one test per class (later)
```

Class prefix is `S46_C15004_`, mapping to directory `src/main/php/S46/C15004/`
(underscores in class names are the PSR-0 namespace separators, so the directory
components `S46` and `C15004` contain no underscores).

### Dependencies

Use composer to pull `ryprop/nife` (Request/Response/Blob are the public,
embeddable API — this will be used as a library from another website) and
`togos/action` (the `TOGoS_Action` marker interface that PageActions implement).
Both install with zero transitive dependencies.

### CLI/web seam

All logic lives in components reached through the Registry; `util/` scripts and
`www/bootstrap.php` are thin entry points that just
`$registry = require __DIR__.'/../init-environment.php';` and call components.
Importing is a component (`TOGETLTSVImporter`), so the same code backs both the
CLI loader and any future web-triggered reload. For now we load by command line.

### Database schema

The five TOGETLTSV columns become the five statement-table columns, no
surrogate `id` and no separate `datatype` column:

```sql
CREATE TABLE statement (
  source TEXT NOT NULL, location TEXT NOT NULL,
  subject TEXT NOT NULL, predicate TEXT NOT NULL, object TEXT NOT NULL,
  PRIMARY KEY (source, location, subject, predicate, object)
);
```

`INSERT OR IGNORE` on the 5-tuple gives idempotent reloads, since identical
source/location/subject/predicate/object rows are by nature indistinguishable.
This lean schema owns `out/thedb.sqlite3`; the `make` recipe deletes any existing
file first (the old richer Java-loaded DB there is disposable). We do not keep a
second DB file in parallel — the database is recreatable from the
`fixtures/demo/*.togetltsv` streams at any time, so it doesn't matter.

### Terminology: URI and "IDB ref"

Drop the `IRI` naming; a URI is just a URI (we are not concerned with non-ASCII
URIs here). The new PHP uses "URI"; the surviving Java keeps `IRI` for now
(rename is a later sweep).

A term stored in the `source`/`subject`/`predicate`/`object` columns is an
"IDB ref": a URI-shaped name owned by the database/importer, loosely
`type IDBRef = string`. PHP has no native type alias, so it's by convention:
variables get the `IdbRef` suffix (`$subjectIdbRef`), the type reads `IDBRef`
in prose/comments.

Formally an IDB ref expands to a pipeline of one or more URI / URI-like tokens
separated by `|` (usually just one). The `|` is not valid in a URI, so it's a
safe delimiter and we keep `data:,…|xsd:integer` intact for now; we can revisit
the `|` handling later. This is distinct from RDF predicate *names*, which
still must not carry a `-ref` suffix.

### MVP restraint

- Store full expanded URIs. Do NOT compress via an alias table yet, and do NOT
  rewrite `data:` to a shorter `d:` prefix. (An `idb_reference` alias table is
  possible later; measure and discuss before adding it — the demo has ~5837
  statements and ~1.06 MB of term text, with high repetition, so the door is
  left open deliberately.)
- Importer expansion: expand `#alias` prefixes on the leading ref of each term;
  leave everything from the first `|` onward verbatim. `data:` payloads carry no
  alias, so they're already left alone.
- Pages start minimal: list document imports, per-import, per-subject.
  Special-purpose views come later, driven as needed.

### Not in this step

The Java loader (`cli/LoadCommand`, `db/*`) and its richer schema are still in
the tree and their unit tests still pass; deleting that code is a separate later
step. But `make`'s `out/thedb.sqlite3` target switches from `togetl load` to the
PHP `util/load-togetltsv`, so the browsed DB is now the lean 5-column schema.
The Java `togetl load` command remains available for its own tests.

