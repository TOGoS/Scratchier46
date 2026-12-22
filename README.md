# Scratchier46-C15011: HELO Listener

Listens for UDP datagrams -- IPv4 or IPv6, unicast or broadcast --
on a caller-specified port and hands each one to a pluggable
backend. The starter backend prints each datagram to stdout as a
framed block: a line of 63 '#' characters, `source` and
`content-length` header lines, a blank line, the content, then the
same frame line again.

## Usage

    mvn package
    java -jar target/s46-c15011-0.0.1-SNAPSHOT.jar [options] port

There is no default port; the port argument is required.

Options:

- `--backend=name` -- which backend to feed (default: `print`)
- `--bind=address` -- local address to bind; the default is the
  wildcard address, and IPv6 literals are accepted
  (e.g. `--bind=::`)

Example session: with the listener running on port 9999, sending
`hello, LAN` as a UDP datagram to that port produces

    #################################################################
    source 192.0.2.10:54321
    content-length 10

    hello, LAN
    #################################################################

The `source` host is wrapped in square brackets when it is IPv6
(`source [2001:db8::1]:54321`); `content-length` counts payload
bytes, not characters.

Stdout carries only framed payload content; status and usage
messages go to stderr.

## Backends

A backend is a `ThrowingConsumer<Packet, IOException>`: one method,
given the received `Packet` (sender address + payload bytes). The
listener pushes packets into the core `MultiSink` with that same
protocol, and the core fans each packet out to every backend.
Register new backends by name in `Backends`; the CLI's
`--backend=name` flag selects among them.
The `print` backend (the default) prints text payloads as UTF-8
text; payloads that are not text print as a one-line
`<N non-text bytes: hex>` summary.

## Development

    mvn test      # unit tests; no external network access required
    mvn package   # build the runnable jar

See AGENT-DEVLOG.md for the running implementation notes.
