# Setup

What this project needs, and how to get it on Debian or Alpine.

## What you need

| Component | Needed for | Debian 13 | Alpine |
| --- | --- | --- | --- |
| PHP CLI + `pdo_sqlite` | importer (`util/load-togetltsv`) and browser | `php-cli php-sqlite3` | `php php-cli php-pdo_sqlite` |
| Composer | install PHP dependencies (`vendor/`) | `composer` | `composer` |
| curl, ca-certificates | composer downloads | apt | apk |

`scripts/install-deps.sh --distro debian|alpine` installs all of the above.

## Quick start

```sh
scripts/install-deps.sh --distro debian   # or alpine
make                                      # composer install, lint, load demo streams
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
