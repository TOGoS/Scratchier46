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

Likely next steps, if this survives contact with actual listening:
- commit-message ingestion as a second script source (cron/systemd timer),
- a per-line `--output-dir` pass for section-per-file assembly (multi-voice
  headings experiment is cheap: different voice for "Chapter N" lines),
- static RSS in episodes/ so a phone podcast app can pull the feed over LAN,
- and, if the agent-generated format feels too polished, an edit window:
  queue the transcript, edit, then synthesize on demand.
