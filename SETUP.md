# Setup

What this project needs, and how to get it on Debian or Alpine.

## What you need

| Component | Needed for | Debian 13 | Alpine |
| --- | --- | --- | --- |
| JDK 8 | Java loader build, tests, CLI | not in apt; use `scripts/get-jdk.sh` or your own JDK 8 | `openjdk8-jdk` |
| SQLite JDBC jar | `togetl load`, database tests | fetched by `make` | same |
| curl, ca-certificates | fetch scripts | apt | apk |
| PHP CLI + PDO SQLite | read-only browser in `web/` | `php-cli php-sqlite3` | `php php-pdo_sqlite` |

`scripts/install-deps.sh --distro debian|alpine` installs the apt/apk rows.
`make` fetches the SQLite JDBC jar when it is missing.

## Quick start

```sh
scripts/install-deps.sh --distro debian   # or alpine
scripts/get-jdk.sh                        # skip if JAVA_HOME already points at JDK 8
make
make run-web-server
```

See [web/README.md](web/README.md) for browser pages and options.
