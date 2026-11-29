# Setup

What this project needs, and how to get it on Debian or Alpine.

## What you need

| Component | Needed for | Debian 13 | Alpine |
| --- | --- | --- | --- |
| JDK 8 | Java loader build, tests, CLI | not in apt; use `scripts/get-jdk.sh` or your own JDK 8 | `openjdk8-jdk` |
| SQLite JDBC jar | Java loader + its database tests | fetched by `make` | same |
| Composer + PHP CLI | browser and the PHP importer | `php-cli php-composer` | `php php-pdo_sqlite composer` |
| PHP PDO SQLite (`pdo_sqlite`) | `util/load-togetltsv`, the browser | in `php-cli`/`php-sqlite3` | `php-pdo_sqlite` |
| curl, ca-certificates | fetch/composer downloads | apt | apk |

`scripts/install-deps.sh --distro debian|alpine` installs the apt/apk rows.
`make` runs `composer install` (populating `vendor/`) and loads the demo streams;
the SQLite JDBC jar is fetched on demand.

## Quick start

```sh
scripts/install-deps.sh --distro debian   # or alpine
scripts/get-jdk.sh                        # skip if JAVA_HOME already points at JDK 8
make
make run-web-server                       # http://localhost:8080/
```

## Database

`out/thedb.sqlite3` holds the lean 5-column `statement` table and is recreated
from the committed `fixtures/demo/*.togetltsv` streams. Load by hand with:

```sh
php util/load-togetltsv --reset fixtures/demo/3DPrintingData.togetltsv \
                        fixtures/demo/namespaces.togetltsv
```

See [README.md](README.md) for the layout and [DEVLOG.md](DEVLOG.md) for the
schema and terminology decisions.
