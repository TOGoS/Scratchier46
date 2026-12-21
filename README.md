# Maven version bumper

Build with `mvn verify`. Run from the directory containing `pom.xml`:

```
java -jar path/to/s46-c15010-0.0.1-SNAPSHOT.jar [-b] [-c] [-t] [--tag-prefix=PREFIX] X.Y.Z[-suffix]
```

Use `--help` to display the command-line options.

The project's own version is updated in `pom.xml` and, when present,
`pomAggregate.xml`. Direct dependencies in the aggregate whose group and
artifact match the main project are updated too. A missing direct project
version is an error; inherited versions are not changed. When an aggregate
is present, the main project's group and artifact IDs must be literal, and
matching aggregate dependencies must have explicit versions. A dependency
version of `${project.version}` is retained. XML is parsed and serialized
as UTF-8, so formatting and the XML declaration may change.

* `-c`: commit the changed POMs with message `Bump version to <version>`.
  Existing changes to those files will be included in the commit.
* `-t`: tag the release commit; requires `-c`. On a branch named
  `subtrees/<project>/...`, the default tag is
  `subtrees/<project>/<version>`; otherwise it is `<version>`.
* `--tag-prefix=PREFIX`: override the prefix, including any desired
  trailing slash. An empty prefix is allowed; requires `-t`.
* `-b`: after the first bump (and optional commit and tag), bump again
  to the next odd patch with `-SNAPSHOT`. Requires an even patch number;
  the second commit, if requested, is not tagged.

Both POMs are validated and prepared before either is replaced. File
replacement and Git operations can still fail partway through; inspect
the working tree before retrying.
