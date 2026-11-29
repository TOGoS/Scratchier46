# Agent instructions for Scratchier46-C15004

For general instructions
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

## What this project is

Scratchier46-C15004 (split out from Scratch38-S0036 / TOGETL)
loads TOGETLTSV 202601 statement streams into SQLite
and provides a read-only web browser in `www/`.

Planned direction: re-implement the loader in PHP so loading and browsing form
one cohesive PHP project. The Java loader is kept for now (its build/tests stay
green) and removal is a separate later step tracked in `TODO.org`.

## Structure and conventions

Follows the Phrebar / PHPTemplateProject layout and PHP style (smart tabs for
leading indentation, same-line braces):

- Class prefix `S46_C15004_` -> directory `src/main/php/S46/C15004/` (underscores
  in class names are PSR-0 namespace separators; directory names have none).
- Components reach siblings via the Registry (`$this->database`, `$this->router`).
- `init-environment.php` builds and returns the `$registry`; `util/` scripts and
  `www/bootstrap.php` are thin entry points over those components.
- Public API is Nife: pages return `Nife_HTTP_Response`/`Nife_Blob`, so the
  browser can be embedded from another site.
- Terminology: "URI" (not "IRI"); term-column values are "IDB refs" (see
  `DEVLOG.md`). Predicates still must not carry a `-ref` suffix.
- The browsed DB is `out/thedb.sqlite3` with the lean 5-column `statement`
  table, recreated from `fixtures/demo/*.togetltsv` by `util/load-togetltsv`.

## Validation

```sh
make
```

Runs the Java build + tests, `composer install`, and the PHP load of the demo
streams into `out/thedb.sqlite3`. Serve with `make run-web-server`.
