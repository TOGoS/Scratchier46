# Agent instructions for Scratchier46-15004

For general instructions
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

## What this project is

CRAT-15004 (split out from Scratch38-S0036 / TOGETL) loads TOGETLTSV 202601 statement streams and importer reports into SQLite and provides a read-only PHP browser in `web/`.

Planned direction: eventually replace the Java loader with a PHP implementation so that loading and browsing form one cohesive PHP project.

## Validation

```sh
make
```

Runs the Java build, database loader unit tests, and loads the demo TOGETLTSV streams from `fixtures/demo/` into `out/thedb.sqlite3`.
