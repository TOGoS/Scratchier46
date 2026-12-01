#!/bin/sh
# Human-readable end-to-end demo: scans a grab-bag of interesting files
# (or the paths you pass as arguments) and pretty-prints the derived
# properties per file.
set -u

root="$(cd "$(dirname "$0")/.." && pwd)"
jar="$(ls "$root"/target/s46-c15007-*.jar 2>/dev/null | head -1)"
if [ -z "$jar" ]; then
	echo "No jar found; run 'make jar' first." >&2
	exit 1
fi

if [ "$#" -gt 0 ]; then
	candidates="$*"
else
	candidates="
$root/pom.xml
$root/README.md
$root/AGENT-DEVLOG.md
$root/scripts/fixtures.txt
$root/tools/TJFetcher.jar
$root/fixtures/downloaded/p1011.png
$root/fixtures/downloaded/TOGoS-Mulker_9.mp3
$root/fixtures/downloaded/TOGoS-Phangheiser_2021.0.7.mp3
$root/fixtures/downloaded/p1060-TGx7.stl
$root/fixtures/downloaded/TOGoS-Mulker_12.ogg
"
fi

paths=""
for p in $candidates; do
	[ -e "$p" ] && paths="$paths $p"
done
if [ -z "$paths" ]; then
	echo "Nothing to scan (missing fixtures? try 'make fixtures')." >&2
	exit 1
fi

jsonl=$(java -jar "$jar" --jobs=2 $paths)

if command -v python3 >/dev/null 2>&1; then
	printf '%s\n' "$jsonl" | python3 -c '
import json, sys
for line in sys.stdin:
	if line.strip():
		print(json.dumps(json.loads(line), indent=1, sort_keys=False))
'
else
	printf '%s\n' "$jsonl"
fi
