# TOGETLTSV SQLite Loader and Web Browser (Scratchier46-CRAT-15004)

Loads TOGETLTSV 202601 statement streams and importer reports into a SQLite
database and serves a read-only PHP browser over the result.

Split out from Scratch38-S0036 (TOGETL), which handles converting source
documents (TEF, Org, music) into TOGETLTSV streams.

## Build and Demo

```sh
./scripts/install-deps.sh --distro debian   # or --distro alpine; see SETUP.md
./scripts/get-jdk.sh          # only if no JDK 8 on PATH or in JAVA_HOME
make
```

`make` builds the loader, runs the tests, fetches the SQLite JDBC jar if
missing, and loads the sample streams in `fixtures/demo/` into
`out/thedb.sqlite3`.

`make run-web-server` then serves the database read-only at
<http://localhost:8080/>.

## Usage

```sh
# Load TOGETLTSV streams and importer reports into SQLite.
./togetl load --db=out/thedb.sqlite3 \
    --input=fixtures/demo/3DPrintingData.togetltsv \
    --report=fixtures/demo/3DPrintingData.report.tsv \
    --input=fixtures/demo/namespaces.togetltsv

# Browse read-only.
TOGETL_DB=out/thedb.sqlite3 php -S localhost:8080 web/router.php
```
