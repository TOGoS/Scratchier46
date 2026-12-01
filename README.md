# TOGETLTSV Loader and Web Browser (TSoft1010)

A read-only web browser over TOGETLTSV statement streams loaded into SQLite.

Split out from Scratch38-S0036 (TOGETL), which converts source documents into
TOGETLTSV. This project focuses on loading those streams and browsing them.
(Developed as Scratchier46-C15004; renamed to the TOGSOFT number TSoft1010,
like TSoft1009 before it, when preparing for standalone Composer packaging.)

## Layout

This follows the Phrebar / PHPTemplateProject conventions:

- `composer.json` - PHP package/dependency info (Composer). Pulls `ryprop/nife`
  and `togos/action`.
- `init-environment.php` - loads the autoloader and builds the Registry.
- `init-error-handling.php` - robust early error/exception logging.
- `init-test-environment.php` - bootstrap for the test runner.
- `config/` - deployment config; only `*.example` files are checked in.
- `www/` - web document root (`bootstrap.php`, static assets).
- `util/` - thin command-line entry points (executables, no `.php` extension).
- `src/main/php/TOGoS/TS1010/` - application components (Registry, Router,
  Database, TOGETLTSVImporter, TOGETLTSVParser, LineSplitter,
  DBStatementInserter, PageUtil, PageAction/*).
- `src/views/php/` - view templates.
- `out/` - generated: the loaded `out/thedb.sqlite3`.

## Terminology

Values are called **URIs** (not IRIs). Anything stored in the
`source`/`subject`/`predicate`/`object` columns is an **IDB ref** by convention
(see `DEVLOG.md`): a URI-shaped name owned by this database. The browser returns
Nife `HTTP_Response`/`Blob` objects, so it can be embedded from another site.

## Build and Run

```sh
make            # composer install + lint, then load the demo streams
make run-web-server   # load the demo DB and serve at http://localhost:8080/
```

To load streams by hand:

```sh
php util/load-togetltsv --reset fixtures/demo/3DPrintingData.togetltsv \
                        fixtures/demo/namespaces.togetltsv
```

The database is disposable and recreated from the committed TOGETLTSV streams on
demand. See [SETUP.md](SETUP.md) for prerequisites.

## Status

- **PHP importer:** loads TOGETLTSV streams into the lean schema; exercised by
  `util/load-togetltsv` (CLI) and the Makefile. (A prior Java loader was retired
  once the PHP importer covered what the browser needs; see `DEVLOG.md`.)
- **PHP browser:** minimal skeleton - imports list, per-import, and per-subject
  pages. Special-purpose views come later.
- **Schema:** lean 5-column `statement` table, no surrogate id.
