# UI platform and agenda app brainstorm

Date: 2026-12-09
Status: brainstorming notes (not a decision)

## Context

Two related questions:

1. What should be the go-to UI platform for personal tools?
2. What would a useful personal agenda app look like, especially one that can
   pull from TSoft1010-style project data plus private/personal data?

Constraints and preferences noted in discussion:

- I mostly work in a terminal anyway.
- There is an existing Deno TUI framework that could be reused.
- Kitty can display images, which makes richer terminal output plausible.
- X works well for line art / windowed GUI apps (WSLg makes this convenient in
  WSL), and has useful drawing primitives.
- Web is powerful but usually means running a server, which is operational
  friction (OpenTunnel helps for sharing, but not for "just run it").
- Java AWT makes sense for Java programs and can sit on top of X.
- Network transparency matters: run on a remote Linux-ish machine, get UI
  locally (terminal or a window), and ideally mix terminal commands with a GUI
  view of the same state.

## 1. Go-to UI platform

### Candidates

| Platform | Strengths | Costs / risks | Best for |
| --- | --- | --- | --- |
| Terminal / TUI | Zero-deploy, SSH-native, fits existing workflow, composable with shell, easy to log/script | Layout/input limits, discoverability, graphics are limited (unless Kitty/sixel) | Default interface for task/agenda/admin tools |
| X11 | Network-transparent windows, good for line art/canvas, works with existing desktop tools (`gitk`, `emacs`) | Forwarding setup/latency, font/rendering quirks, less universal than web | Geometry viewers, diagrams, "second window" visualizations |
| Java AWT/Swing | Solid for Java apps, can target X, mature widgets | Heavy runtime/feel, not the main stack, higher UI boilerplate | Only when the app is already Java |
| Web (local server) | Richest interaction, portable UI, easy remote/mobile access via tunnel, good for dashboards | Server lifecycle/auth/state, browser dependency, more moving parts | Shared/visual dashboards, mobile access, complex forms |

### Recommendation: terminal-first, with a small UI contract

Do not pick one platform for everything. Pick a default and make other frontends
cheap.

- **Default:** TUI/CLI for personal workflow tools.
- **Secondary:** X window for cases that genuinely need canvas/line art.
- **Optional:** local web UI when a browser is the right surface (mobile,
  rich layout, sharing).

The key design move is to keep core logic independent of rendering:

```text
data sources -> domain model / queries -> view model -> renderer
                                              |- TUI (default)
                                              |- plain text / JSON (for scripts)
                                              |- web (optional)
                                              `- X/canvas (special cases)
```

This preserves network transparency: the core can run remotely and expose a
text/TUI interface over SSH, while a local renderer can also connect to it if
needed.

### Terminal-specific notes

- The existing Deno TUI framework is a strong reason to make TUI the default.
- Treat "plain text output" as the lowest common denominator; TUI is an
  enhancement, not a requirement.
- Kitty graphics protocol is promising for occasional images/plots/previews, but
  it should be capability-detected and optional (fallback to ASCII/Unicode).
- A nice pattern: `app` opens TUI; `app --json`/`app next` prints scriptable
  output. Same engine, two surfaces.

### X-specific notes

- X is attractive for the "run remote, pop a local window" case, especially for
  line art and geometry.
- It is a good fit for a companion visualizer, less good as the primary agenda
  UI.
- If X is used, keep the protocol/simple: the app emits drawing commands or a
  small scene description rather than entangling domain logic with widget code.

### Web-specific notes

- Web is best when the value is visual richness or remote/mobile access.
- Keep it "local-first, server only when opened": start on localhost, no
  always-on daemon required.
- If sharing is needed, OpenTunnel is the escape hatch, not the default.

### Practical default

For a new personal tool:

1. Build a CLI command with stable text/JSON output.
2. Add a TUI mode on top of the same query engine.
3. Add a web or X view only for the specific screens that need it.

## 2. Agenda app

### The problem

Org-mode agenda already solves much of this, but the desired tool is more
personal and opinionated:

- Pull tasks/appointments from TSoft1010-style data.
- Also include private personal items (dentist, taxes, email) that should not be
  published with project metadata.
- Suggest what to do now, with time-boxed options.
- Adapt to energy/mood ("antsy? time for a walk"; "not feeling it" -> suggest
  another).
- Be easy to run in the normal terminal workflow.

### Learn from org-mode, don't necessarily replace it

Org agenda is worth learning/borrowing from:

- scheduled/deadline/timestamp semantics
- tags, categories, priorities, effort estimates
- agenda views as queries over many sources

A personal app can still be useful if it adds:

- unified personal + project sources with clear privacy boundaries
- suggestion engine (not just a list)
- quick capture/deferral feedback loop
- low-friction TUI

Possible interop: read `.org` files or export/import, so existing org data is
not stranded.

### Data model

Use the same basic structure across public/project and private/personal data,
but keep storage separate.

Suggested sources:

- TSoft1010 database / exported view (projects, tasks, statuses)
- Private local database (same schema, personal-only items)
- Optional calendar import (`.ics`) for appointments
- Optional local notes/org files

Suggested core fields (minimal):

- `id`
- `title`
- `kind` (`task`, `appointment`, `habit`, `break`, `admin`)
- `status` (`todo`, `next`, `waiting`, `done`, `someday`)
- `scheduled_at` / `due_at` / `start_at` / `end_at`
- `estimate_minutes`
- `priority` / `importance`
- `energy` (`low`, `medium`, `high`) and `mode` (`focus`, `admin`, `errand`, `walk`)
- `context` (`home`, `computer`, `phone`, `out`)
- `source` (`ts1010`, `personal`, `calendar`, ...)
- `private` / `publishable` flag
- `notes` / `url` / `project`

The privacy rule should be structural, not accidental: personal DB is separate,
and exported/public views only read publishable sources.

### Storage / runtime shape

Aspirational direction: use an intermediate SQLite database as a separation
layer between source files and the application, even when the data could be
loaded directly into memory.

- **Ingest:** delegate TEF/source loading to `togetl` (`/home/tog/proj/Scratch38-S0036`)
  instead of duplicating TEF parsing in the agenda app. `togetl` can watch/import
  files into SQLite and expose everything it already understands.
- **Read model:** the TUI/CLI queries SQLite (or an in-memory view derived from
  it) for "what now?" This keeps UI code independent of file formats.
- **Live updates:** TUI watches the DB (or polls a revision/mtime) while another
  process watches source files and reloads them via `togetl`; save file -> import
  -> DB changes -> TUI refreshes.
- **Privacy split:** personal/private sources can be imported into a separate
  local DB (or separate tables) with the same schema; publishable TS1010 data can
  be attached/read-only. The separation makes "never publish personal rows"
  structural.
- **MVP fallback:** direct file slurp (ListToDo27-style) is fine for a prototype,
  but the SQLite/togetl path is the preferred architecture to grow into.

### Suggestion behavior

The agenda should produce a small set of options, not an overwhelming master
list.

Example output:

```text
Now 13:00-13:30 (30 min, low energy, admin)
  1. Reply to dentist email
  2. Scan tax document and note the due date
  3. Not feeling it -> suggest something else

Also reasonable:
  - Take a 10-minute walk (antsy / been sitting)
  - Quick win: pay one small bill
```

Selection actions:

- `do` / `start` (optionally starts a timer)
- `done`
- `snooze 20m` / `later today`
- `not feeling it` (record reason/tag)
- `too big` (split)
- `blocked`

The "not feeling it" choice is useful data: it can steer away from that mode
(e.g. admin) and toward a walk, small win, or different context.

### Scheduling heuristics (simple first)

- Prefer due/soon appointments first.
- Fit suggestions to available time block and current energy.
- Mix in breaks/walks after long focus or when user signals restlessness.
- Avoid repeating recently skipped suggestions.
- Keep a small "admin nag" budget so annoying tasks surface, but do not dominate.

No need for ML. A transparent scoring function with reasons is better:

```text
Picked because: due today, 15 min, low energy, matches "computer" context.
```

### MVP

1. `agenda next` - print 1-3 suggestions with reasons.
2. `agenda day` - show today's appointments + suggested blocks.
3. `agenda add` - quick capture into personal local store.
4. `agenda done|snooze|skip` - record feedback.
5. TUI view over the same commands.

Data source for MVP can be a local file/SQLite only; TS1010 import comes after
the suggestion loop feels good.

## Open questions

- Is the Deno TUI framework keyboard-first only, or does it also handle mouse?
- Should the agenda's canonical store be SQLite, org files, or both?
- What is the cleanest TS1010 export/query interface to consume (DB, dump,
  API, generated file)?
- How should private/public boundaries be represented so "publish" can never
  accidentally include personal rows?
- Is "agenda" one app, or a small family of CLI commands (`next`, `day`,
  `capture`, `review`)?
- Where should Kitty-image previews fit, if anywhere (probably not MVP)?

## Suggested next concrete step

Prototype a terminal-first `agenda next`:

- local SQLite or JSON data file
- a handful of task fields (title, due, estimate, energy, context, kind)
- one command that prints 3 options and records the chosen/skip action

If that feels good, add TS1010 import and a TUI. If a visual calendar/timeline
is needed, add a small web or X view over the same model.

Prototype note (2026-12-09): `agenda-proto.tef` + `agenda-tui-proto.ts` are a
minimal file-slurp TUI (no input, live refresh on file mtime). Next iteration
can switch the loader to a `togetl`-populated SQLite DB for the separation
layer.