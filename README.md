# TOGETLTSV Loader and Web Browser (TSoft1010)

A read-only web browser over TOGETLTSV statement streams loaded into SQLite.

Split out from [Scratch38-S0036](https://github.com/TOGoS/Scratch38/tree/subtrees/s0036/master),
a Java program for extracting data from various personal documents
and emitting them as [TOGETLTSV](https://www.nuke24.net/docs/2026/TOGETLTSV202601.html).

## Architecture

Standard Phrebar project architecture:

The whole project is usable standalone or as a library.

The browser returns Nife `HTTP_Response`/`Blob` objects, so it can be embedded from another site.

Functions are written in a 'mostly functional' style,
where side-effects are delayed as long as possible.

## Layout

This follows the Phrebar / PHPTemplateProject conventions:

- `composer.json` - PHP package/dependency info (Composer). Pulls `ryprop/nife`
  and `togos/action`.
- `init-environment.php` - loads the autoloader and builds the Registry.
- `init-error-handling.php` - robust early error/exception logging.
- `init-test-environment.php` - bootstrap for the test runner.
- Environment: `TOGETL_DB` selects the database file (default `out/thedb.sqlite3`).
  No JSON config files. Link base paths are derived per request (relative),
  not configured.
- `www/` - web document root (`bootstrap.php`, static assets).
- `util/` - thin command-line entry points (executables, no `.php` extension).
- `src/main/php/TOGoS/TS1010/` - application components (Registry, Router,
  Database, TOGETLTSVImporter, TOGETLTSVParser, LineSplitter,
  DBStatementInserter, PageUtil, PageAction/*).
- `src/views/php/` - view templates.
- `out/` - generated: the loaded `out/thedb.sqlite3`.

## Terminology

All values are referenced by URI.

In general, "**reF**" is used to mean a by-name reference
which may be a URI or some shorthand
whose resolution rules depend on context.

In the SQLite database, anything in the `source`/`subject`/`predicate`/`object` columns
is an **IDB ref** by convention: a URI-shaped name owned by this database.

## Build and Run

```sh
make                  # composer install + lint, then load the demo streams
make run-web-server   # load the demo DB and serve at http://localhost:8080/
```

To load streams by hand:

```sh
php util/load-togetltsv \
	fixtures/demo/3DPrintingData.togetltsv \
    fixtures/demo/namespaces.togetltsv
```

Streams declare a stable source-file entity (`togetl:sourceFile`), so
re-importing an updated document adds a second import of the same entity;
the whole load runs in one transaction. Pass `--supersede` to also drop
older imports of the entities just loaded (plain loads never delete).
`php util/gc-imports` reports stale versions and entity-less imports
(report-only by default; `--stale-versions` / `--identity-less` to delete).
To pick a survivor among versions already in the database, without
re-loading anything: `--keep <ref>` (import source URI, document URI, or a
unique suffix like `togetl:document-import:V3`) drops every *other* import
of that one's entity -- keeper is chosen by identity, never by arrival.

The database is disposable and can be recreated from TOGETLTSV streams on demand.
See [SETUP.md](SETUP.md) for prerequisites.

## Status

- **Importer**: loads TOGETLTSV streams into the SQLite database; exercised by
  `util/load-togetltsv` (CLI) and the Makefile.
- **Browser**: provides a web interface to look at the data.
  Currently somewhat skeletal, but has specialized views for TOGoS's '3D Parts'
  data, including a filterable parts list with two layouts
  (`/parts?$anyText:containsWords=filament+port&$format.layout=list`).
  Goal is to be able to 'nicely' show information on various types of things.
- **Schema**: lean 5-column `statement` table, no surrogate ID.
- **Known inefficiency**: text search decodes every candidate `object`
  per-row via a SQL callback (`togetltext`); fine at demo scale, and the
  scale answer (a derived FTS5-trigram index) touches the import, supersede,
  and filter layers, so it is deferred rather than half-adopted.
