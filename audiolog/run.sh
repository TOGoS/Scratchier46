#!/bin/sh
# Synthesize an audiolog script with piper (pipx piper-tts).
# Usage: ./run.sh [script.txt] [voice]
#   default script: newest .txt in this directory
#   default voice:  en_US-lessac-medium  (auto-downloaded on first use)
set -eu
here=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
export PATH="$HOME/.local/bin:$PATH"

input=${1:-$(ls -t "$here"/*.txt | head -1)}
voice=${2:-en_US-lessac-medium}
out="$here/episodes/$(basename "$input" .txt)-$voice.wav"
mkdir -p "$here/episodes" "$here/voices"

echo "input: $input"
echo "voice: $voice  (cached in $here/voices)"

# one-time voice fetch (~60 MB), skipped when present; the pipx piper shim's
# shebang names the venv python that can import piper_tts.
if [ ! -f "$here/voices/$voice.onnx" ]; then
	venv_python=$(sed -n '1s/^#!//p' "$(command -v piper)" | awk '{print $1}')
	"$venv_python" -m piper_tts.download_voices "$voice" --data-dir "$here/voices"
fi

piper -m "$voice" --data-dir "$here/voices" -i "$input" -f "$out" --sentence-silence 0.4 --length-scale 1.05

# duration, no extra deps:
python3 - "$out" <<'EOF'
import sys, wave
w = wave.open(sys.argv[1]); print("wrote %s: %.1f seconds, %d Hz mono" % (
    sys.argv[1], w.getnframes() / w.getframerate(), w.getframerate()))
EOF
