# Contributing

This project is intentionally lightweight.
The main conventions are here so that generated agents and humans follow the same rules.

## Design principles

Aim for simplicity in API, then simplicity in implementation. Specifically,
recovering from badly-formed input is a non-goal. Known typos should be errors.
Other unrecognized terms should be warnings. Erroneous syntax (malformed TOGETLTSV
lines, unclosed tags in Org/JSON/XML, etc.) are definitely errors. Continue
parsing only when doing so does not complicate the parser implementation.

**Do** make an effort to provide clear and specific error messages
so that problems in the source material can be easily identified and corrected
(this is one reason we carry line/column location through the entire pipeline),
or parser rules can be adjusted to accommodate intentional variations.

## Documentation

Avoid redundant documentation -- it becomes confusing when things change.

Do not document implementation details in README or archived plan documents.

The code itself is the canonical source of truth about the code.
Design decisions and the change-request backlog live in the issue tracker / PR
discussion and `TODO.org`.

When in doubt, avoid cluttering README.
Notes about the current implementation, changes you have made, or changes you are
planning may go into DEVLOG.md under a header of the form
"## <date> - <title> - <your name>".

## PHP style

Follow Phrebar / PHPTemplateProject conventions:
[smart tabs for leading indentation](http://www.nuke24.net/docs/2012/Tabs.html),
opening braces on the same line for functions and control structures.
Class prefix `TOGoS_TS1010_` maps to directory `src/main/php/TOGoS/TS1010/`.

## Project notes and agent handoff

- Keep changes consistent with the architecture described in README.md
  and the design / documentation principles indicated above.
- [AGENTS.md](./AGENTS.md) provides a reasonable primer for Clankers who
  are asked to contribute.

A good prompt to get your sessions primed:

> I would like you to internalize the information in AGENTS.md and perhaps do some extra reading on the side.
> I will then fork this conversation for new tasks in order to have the core information cached.

In VS Code, you can then `/fork My new pre-primed session` to have that info cached
and save some processing time.  OpenCode provides similar facilities.

## Tooling

- `make` lints the PHP, fetches composer dependencies, and loads the demo
  TOGETLTSV streams into `out/thedb.sqlite3`. See the [Makefile](./Makefile).
- `make run-web-server` serves the browser at <http://localhost:8080/>.
