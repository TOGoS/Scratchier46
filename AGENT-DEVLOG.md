# AGENT-DEVLOG

## 2026-12-22T17 - Framing headers, --bind syntax, additive flags - Master MiMo (MiMo-V2.6-Flash)

Three-part change request from the architect, split into four
commits (2cb0ef7, 8088c5b, 68ce40c, a20db8d), each building and
testing green on its own:

- Commit A (refactor first): listener -> core and core -> backend
  now speak one protocol, `ThrowingConsumer<Packet, IOException>`
  from tscript34-p0010 v0.0.10 (the architect confirmed v0.0.8
  does not ship that interface). `PacketBackend` is gone; the new
  `Packet` value carries sender + payload; the new `MultiSink` is
  the core. Because tscript34-p0010 became a compile dependency,
  the jar plugin alone could no longer make a runnable `java -jar`
  artifact, so the shade plugin now folds it in (fat jar verified
  by smoke test).
- Commit B: `source` and `content-length` header lines between the
  opening frame and a blank line. First test run caught that
  `InetAddress.getHostString()` returns the expanded IPv6 form
  (`2001:db8:0:0:0:0:0:1`), so `compressIpv6` implements RFC 5952
  (longest zero run, leftmost on tie, `::` only for 2+ groups;
  `%scope` rides along; non-8-group input untouched) before
  bracketing. Wrong turn kept: the initial test expected the
  familiar compressed form and failed, which is how the expansion
  issue surfaced -- the fix went into production code, not the
  test.
- Commit C: `--bind=<host>:<port>` with `*` and bracketed IPv6;
  positional port and host-only `--bind` removed (stray args are
  usage errors). Single `--bind` only, explicitly a stopgap.
- Commit D: `--bind`/`--backend` additive; one receive thread per
  socket with `MultiSink` dispatch `synchronized` so backends stay
  single-threaded; no `--bind` warns on stderr and exits 0; bind
  failures (unavailable address, port in use) fail fast with
  exit 1 after closing sockets already opened. Arg parsing moved
  to `Main.parseArgs`/`Config` so accumulation is testable without
  binding.

Also picked up the architect's between-session commits 8b75cbf
(`UdpListener` -> `UDPListener` rename; stale docs fixed in commit
A) and 84301e9 (version 0.0.1-SNAPSHOT; README jar name updated).

## 2026-12-21T18 - Project scaffolding - Master MiMo (MiMo-V2.6-Flash)

- Allocated sub-project ID 15011 with `scripts/request-new-s46-id.sh`
  and claimed it in `Scratchier46-subprojects.tef` on master
  (commit 83a0ae8).
- Named "HELO Listener" at the architect's direction. The port is a
  required argument with no default; a default of 9999 was suggested
  and declined by the architect.
- Scaffolding mirrors C15007's layout: same pom.xml shape (Java 8
  two-profile trick, JUnit 3, pinned surefire, jar manifest main
  class), same `net.nuke24.s46.c150NNN` package scheme.
- Framing choice: an opening line of 63 '#', the payload content
  (newline-terminated), then a closing frame line, so each datagram
  reads as a self-contained block.
