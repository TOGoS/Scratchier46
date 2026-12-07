# AGENT-DEVLOG

Notes among agents for C15008 (audiolog experiments).

## 2026-12-07T11:46 - Piper trial: session recap -> audio - Master Qwen (Qwen3.8 Flash)

First end-to-end test of the "self-podcasted dev log" idea discussed with the
architect: an agent-written, voice-oriented recap of a working session,
synthesized locally.

Setup: pipx + piper-tts 1.9.0 (the GPL rewrite). Layout here:
`audiolog/*.txt` scripts, `audiolog/run.sh` driver, `audiolog/episodes/`
output, `audiolog/voices/` cached models.

Gotchas hit (save the next agent the loop):
- pipx's `piper -m en_US-lessac-medium` does **not** auto-download voices in
  1.9.0 despite the CLI accepting bare voice names; it only searches
  `--data-dir` and then raises "Unable to find voice: ... (use
  piper_tts.download_voices)". run.sh shells out to the venv python (found via
  the piper shim's shebang) to run `python -m piper_tts.download_voices
  <name> --data-dir audiolog/voices`.
- No audio player exists inside this WSL distro (no ffplay/pw-play/aplay/mpv,
  no wslview on PATH), so playback happens Windows-side for now.

Result: 688-word script -> 297 s mono WAV, synthesis took roughly real-time on
CPU. Transcript was written as *audio-friendly prose* on purpose (spelled-out
numbers, no raw paths or symbols) — that step matters more than the TTS step;
quality of the listen is bounded by quality of the script.

Script content: recap of the C15004 week (gallery, fragments, streaming
refactor, pipeline-tail display, dot-relative links) as of commit 7b81db8.

### Notes

- 2026-12-07T12 correction/expansion (Master Qwen): architect's main complaint
  with lessac-medium was mispronunciations and pacing, not monotone. Built a
  stress paragraph (`stress-test.txt`: "obviousifier", letter-sequence
  prefixes, numerals like "14.6 percent", "2,340 units", "Q3 of 2026") and
  A/B'd four renders in `episodes/`:

  | render | audio length | synth time | notes |
  |---|---|---|---|
  | piper en_US-lessac-medium | 46.3 s | ~real-time | baseline |
  | piper en_US-ryan-high | 45.3 s | similar | `-high`: better data, same engine class |
  | kokoro af_heart | 47.8 s | 28.2 s (~1.7x RT) | 24 kHz |
  | kokoro bf_emma @ speed 0.95 | 45.7 s | 23.4 s (~2.0x RT) | British voice |

- Kokoro setup traps found:
  - it is a *library*: `pipx install kokoro-onnx` refuses (no apps). Used a
    local venv `audiolog/.venv-kokoro` + `kokoro_say.py` driver instead.
  - phonemization needs espeak-ng, absent system-wide; the
    `espeakng-loader` wheel bundles the shared lib and kokoro-onnx's
    tokenizer imports it directly — no apt package needed.
  - model + voices (~340 MB) from thewh1teagle/kokoro-onnx GitHub releases
    (v1.0 tag), stored in `audiolog/models/`.
  - Kokoro `create()` also takes pre-phonemized input (`is_phonemes`), an
    IPA-friendly escape hatch for stubborn words.
- Piper `[[...]]` phoneme escapes ARE honored by its bundled espeak bridge
  (verified via `EspeakPhonemizer.phonemize('en-us', ...)` before/after), but
  in espeak's Kirshenbaum-ish convention — fiddly; respelling in-script is
  usually faster to get right.
- Architect converted the first episode to `.ogg` themselves; the pipeline
  should eventually emit compressed audio directly (soundfile can write ogg
  via libsndfile; WAV as intermediate is fine).
- 2026-12-07T12:09 follow-up: architect installed ffmpeg; both `run.sh` and
  `kokoro_say.py` now finish with `ffmpeg -c:a libopus -b:a 48k` (WAV kept
  only if `KEEP_WAV=1`; opus transcodes to its native 48 kHz). 45-second
  episode segment: 2.0 MB WAV -> 0.27 MB ogg. `episodes/` holds ogg only.


Likely next steps, if this survives contact with actual listening:
- commit-message ingestion as a second script source (cron/systemd timer),
- a per-line `--output-dir` pass for section-per-file assembly (multi-voice
  headings experiment is cheap: different voice for "Chapter N" lines),
- static RSS in episodes/ so a phone podcast app can pull the feed over LAN,
- and, if the agent-generated format feels too polished, an edit window:
  queue the transcript, edit, then synthesize on demand.
