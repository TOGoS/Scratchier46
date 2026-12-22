# Agent instructions for Scratchier46-C15011

For general instructions:
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

Read java-style-guide.md before writing code here; tabs for indent,
`public @Override` cuddling, and the usual TOGoS camel-case conventions
are all in play.

## Project shape

- Java 8 (target; builds with `--release 8` on modern JDKs), Maven.
- A blocking UDP receive loop (`UDPListener.listen`) pushes each
  datagram as a `Packet` into the core (`MultiSink`); the
  listener -> core hop and the core -> backend hop speak the same
  protocol, `ThrowingConsumer<Packet, IOException>` from
  tscript34-p0010 (v0.0.10). Backends are registered by name in
  `Backends` and selected with the CLI's `--backend=name` flag
  (default: `print`). One receive thread runs per bound socket;
  `MultiSink` serializes dispatch, so backends need not be
  thread-safe.
- The `print` backend (`TextPrintBackend`) prints each datagram as
  a framed block: a line of 63 '#', `source <host>:<port>` and
  `content-length <n>` header lines (IPv6 hosts bracketed), a blank
  line, the content, then the closing frame line. Text payloads
  print as UTF-8 text; anything else as a one-line length+hex
  summary. Stdout carries only framed blocks; status and usage
  messages go to stderr.
- The port rides in `--bind=<host>:<port>`; there is deliberately
  no default port. `*` means all interfaces (IPv4 and IPv6); IPv6
  hosts are bracketed (`[::1]:9999`). `--bind` and `--backend`
  are both additive -- every packet from every bound address is
  delivered to every backend -- and with no `--bind` at all the
  tool warns on stderr and exits 0 rather than idling. A bind
  failure fails the run: already-open sockets are closed.
- Tests: JUnit 3 (`junit.framework.TestCase`). Tests must not
  require external network access. Loopback-only socket tests are
  allowed (see `UDPListenerTest`) but must be timeout-guarded so a
  regression fails fast instead of hanging.

## Building and testing

- `mvn test` -- unit tests.
- `mvn package` -- build the runnable jar.
