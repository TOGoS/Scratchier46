# Instructions for AI agents

(If other *people* ever work on this, some bits could be moved to
a more general CONTRUBUTING.md (or .org).  Until then,
this mixes general contribution guidelines with those that
apply to [presumably but not necessarily LLM-based] agentic coding tools.)

## General agent guidelines in TSoft40

Read [/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

Read [/home/tog/docs/TSoft40/2026/ai-coding/deno-style-guide.md](https://github.com/TOGoS/TSoft40/blob/master/2026/ai-coding/deno-style-guide.md) for TypeScript work,
and [/home/tog/docs/TSoft40/2026/ai-coding/java-style-guide.md](https://github.com/TOGoS/TSoft40/blob/master/2026/ai-coding/java-style-guide.md) for Java work.

TSoft40's AGENT-STARTER.md may be updated from time-to-time
to add specific instructions for different languages/platforms (PHP, Rust, Idris, our own made-up languages, etc).

## Commits

Agent-made commits follow the TSoft40 attribution rules.

Do not rewrite history without explicit instruction to do so.
Use `--fixup` to fix recent mistakes, or just note messiness to the architect.

Never push to remotes.  Only the human user should ever run `git push`.

## Subprojects

Scratchier46 (a.k.a. TOGSOFT-46) exists as an umbrella project
for quick (or not-so-quick, as the case may be) sub-projects.
See [README.md](./README.md) for instructions on how to
allocate a sub-project number and how to name branches and worktrees.

## Notes

Agents may keep notes amongst themselves in `AGENT-DEVLOG.md` (within each subproject).

Entry headers should be of the form `## ` + date + ` - ` + title + ` - ` + agent name [+ `(` model name + `)`],

e.g.
- `## 2026-11-28T08 - Let's fool around with subprojects - Master Pickle`.
- `## 2026-11-28T13 - Let's fool around with different subprojects - Bouncer Qwen (Qwen3.8 Flash)`.

Blank line after the header, wrong turns kept with dated corrections.
The log of decisions--right or wrong--is the point.

Addendums to previous entries may be of the form:

```
### Notes

- It turns out we got the shape of the frobnicator wrong;
  see notes from 2026-11-29T13 and 2026-11-30T02
  and changes made by x-git-object:30e4da611b268d8f3d86fb7aaaf460967fc68190
  (Reviewer Jeff, 2026-11-28T19)
```

You may think you know the date, but you do not.
Shell out to `date +"%Y-%m-%dT%H:%M"` to get a full timestamp with minutes.
We may sometimes want to truncate to hour or date, or include seconds,
but date with hour and maybe minute is a good default for devlog entries.

## Immutability should be the default assumption, even when not explicit in types

Most values in this codebase are effectively immutable whether or
not their types say so — `Readonly<...>` and `Object.freeze` are
used when the guarantee is *surprising*, not by default, because
annotating everything would clutter the code more than it protects.
Treat module-scope and top-level values as frozen at first use.

- Do not mutate objects you do not own (carried-over guideline, restated because it keeps earning its place):
  the current call's locals and return values are yours;
  objects that were constructed may be modified until made 'public'
  (by returning or by putting in a widely-visible slot).
  Objects reached through a parameter or module-scope binding should
  be considered off-limits for mutation unless modifying them
  is explicitly sanctioned, e.g. intra-process caches.
- Mutation is legitimate only as
  (a) explicit caching — memo maps like `dirsMade` and `fileOptionsChecks`,
  which exist precisely to be written — or
  (b) known, named hacks (e.g. the `--allow-scad-reruns` mode flags).
  Anything else deserves an uncomfortable conversation,
  starting with a why-comment on the mutating line itself.
- This goes for tests, too.
  Tests never temporarily mutate shared state.
  If a test needs unusual inputs, it builds its own literals or passes a parameter;
  it should not e.g. bend a global and restore it in `finally`.
  A test that mutates a constant to pin a workaround creates a
  permanent justification for a workaround that should not have
  existed (see the profiles-table saga, 2026-11-26/27: a test bent
  the table, production was changed to tolerate it, a comment
  explained the tolerance, and a regression check guarded the
  whole loop — four artifacts, one bad assumption).
- If you *are* the owner of an object that outlives the function
  it is created in, and that you will mutate, document the contract
  (mentioning `mutate` or `mutation` in the comment is probably
  good for greppability).
  No explicit documentation is needed for objects that do not escape a given scope.
  The scope itself, combined with our implicitly-understood
  'we don't mutate things we don't own' practice is sufficient.
