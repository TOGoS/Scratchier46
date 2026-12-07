#!/usr/bin/env python3
"""Synthesize a text file to WAV with Kokoro-82M (via kokoro-onnx).

Usage: kokoro_say.py INPUT.txt OUTPUT.wav [VOICE] [SPEED]
  VOICE default: af_heart   (see https://github.com/thewh1teagle/kokoro-onnx
          README for the bank: af_*, bf_*, am_*, bm_* etc.)
  SPEED default: 1.0        (0.9 slower, 1.1 faster)

Model files live in ../models/ relative to this script (kokoro-v1.0.onnx,
voices-v1.0.bin); they are downloaded once by the setup steps in AGENT-DEVLOG.
Like piper, paragraphs are synthesized independently and stitched, so an
episode can regenerate one section at a time later.
"""
import sys, time, wave
from pathlib import Path

HERE = Path(__file__).parent
MODEL = HERE / "models" / "kokoro-v1.0.onnx"
VOICES = HERE / "models" / "voices-v1.0.bin"


def main():
    if len(sys.argv) < 3:
        print(__doc__)
        return 2
    src, dst = Path(sys.argv[1]), Path(sys.argv[2])
    voice = sys.argv[3] if len(sys.argv) > 3 else "af_heart"
    speed = float(sys.argv[4]) if len(sys.argv) > 4 else 1.0
    if not MODEL.exists() or not VOICES.exists():
        print(f"missing model files in {HERE/'models'} — see AGENT-DEVLOG.md", file=sys.stderr)
        return 1

    from kokoro_onnx import Kokoro
    kokoro = Kokoro(str(MODEL), str(VOICES))
    paragraphs = [p.strip() for p in src.read_text(encoding="utf-8").split("\n\n") if p.strip()]

    t0 = time.time()
    frames = b""
    sr = None
    for i, para in enumerate(paragraphs, 1):
        samples, rate = kokoro.create(para, voice=voice, speed=speed, lang="en-us")
        sr = rate
        import numpy
        frames += (numpy.clip(samples, -1.0, 1.0) * 32767).astype("<i2").tobytes()
        # brief inter-paragraph pause
        frames += b"\x00\x00" * int(sr * 0.45)
        print(f"  [{i}/{len(paragraphs)}] ok", end="\r", flush=True)
    print()
    dst.parent.mkdir(parents=True, exist_ok=True)
    with wave.open(str(dst), "wb") as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(sr)
        w.writeframes(frames)
    secs = len(frames) / (sr * 2)
    print(f"wrote {dst}: {secs:.1f} seconds audio, synthesized in {time.time()-t0:.1f}s "
          f"(~{secs/(time.time()-t0):.2f}x realtime), voice={voice}")

    import shutil, subprocess, os
    if shutil.which("ffmpeg"):
        ogg = dst.with_suffix(".ogg")
        subprocess.run(["ffmpeg", "-hide_banner", "-loglevel", "error", "-y",
                        "-i", str(dst), "-c:a", "libopus", "-b:a", "48k", str(ogg)], check=True)
        print(f"wrote {ogg}")
        if os.environ.get("KEEP_WAV", "0") != "1":
            dst.unlink()
    return 0


if __name__ == "__main__":
    sys.exit(main())
