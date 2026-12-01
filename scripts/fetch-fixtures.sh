#!/bin/sh
# Best-effort fixture download: fetches scripts/fixtures.txt entries into
# fixtures/downloaded/ using the vendored TJFetcher (which verifies the
# bitprint of anything it fetches before declaring success).
#
# Deliberately never exits nonzero on fetch failure: gated tests skip
# missing fixtures, so an offline run of `make test` stays green (unit
# tests only). Individual fetch problems are reported as warnings.
set -u

root="$(cd "$(dirname "$0")/.." && pwd)"
dest="$root/fixtures/downloaded"
jar="$root/tools/TJFetcher.jar"
repo='http://togos-fbs.nuke24.net/uri-res/N2R?'

mkdir -p "$dest"

while read -r name urn rest; do
	case "$name" in
		''|'#'*) continue ;;
	esac
	if [ -f "$dest/$name" ]; then
		echo "have   $name"
	else
		echo "fetch  $name"
		if ! java -jar "$jar" -repo "$repo" -o "$dest/$name" "$urn"; then
			echo "WARN: fetch/verify failed for $name ($urn)" >&2
			rm -f "$dest/$name"
		fi
	fi
done < "$root/scripts/fixtures.txt"
