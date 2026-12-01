# GroupMerge

`git group-merge` — group the commits since a base into a single **merge
commit**, so `git log --first-parent` stays neat *without* squashing.

The usual tools push you toward squashing when a topic branch's little
"fix typo / wip / address review" commits would clutter a first-parent
history. But squashing *destroys* the commits. A merge commit groups them
under one node on the first-parent line while keeping every one of them
reachable through the second parent. That's the whole idea:

```
before:  o──a──b──c──d            (HEAD=d, base B=o)

after:   o───────────────M        first-parent line: one entry per group
          └──a──b──c──d─┘        (M = merge, parents (B, d), all commits kept)
```

Equivalent to the manual ritual:

```sh
H=$(git rev-parse HEAD)    # note it down first!
git reset --hard $B
git merge --no-ff $H
```

— but the commit is assembled directly in the object database, so there
is no window in which you're stranded at `$B`, your dirty working tree is
never clobbered, and you don't need to note `H` anywhere.

## Usage

```console
$ git group-merge v1.2.0            # group everything since B under HEAD
$ git group-merge HEAD~5            # N commits, N in one go
$ git group-merge main topic        # merge 'topic' into 'main', grouped
$ git group-merge HEAD~3 -m "Ship the thing"
$ git group-merge HEAD~3 -e         # compose/edit the message first
$ git group-merge HEAD~3 -n         # just print the commit hash, move nothing
```

Options: `-H <rev>` (explicit head), `-m` (repeatable), `-F <file>`
(`-F -` for stdin), `-e`, `-n/--no-update-ref`, `-c/--checkout`, all in
the spirit of `git commit` / `git merge`.

Then, as usual, `git commit --amend` to fix up the message — safe here,
because the index was never touched.

## How it works

The script constructs the merge commit with plumbing instead of moving
you around with porcelain:

| Situation | What happens |
|---|---|
| B is an ancestor of H (the normal "group my last N commits") | The merge is trivially fast-forwardable, so its tree *is* H's tree. `git commit-tree H^{tree} -p B -p H` and done. |
| B and H diverged | A real 3-way merge — computed *without a checkout* by `git merge-tree --write-tree` (git's ort machinery, running inside the object database: rename detection, multiple merge bases, the works). The resulting tree goes into `commit-tree`. |
| The real merge **conflicts** | There is no merged tree yet, and this genuinely requires a working tree. Refuses: *"Can't do this without a checkout"* and lists the conflicted paths. |
| `--checkout` requested (or conflicts expected) | The classic `git reset --hard B && git merge --no-ff H`, leaving standard conflict state for you to resolve and `git commit`. Requires a clean index/worktree to start. |

The branch ref (or detached HEAD) is then moved with `git update-ref`
with an old-value guard, so it fails safely if anything moved the ref
meanwhile. Finally, if the new commit's tree differs from what your
worktree was showing and your worktree was clean, it syncs it with a
`git reset --hard` onto the merge (nothing can be lost). If you had
local changes, it keeps them and just tells you.

The default message mimics `git merge` ("Merge branch 'x'…" / "Merge
commit 'abc'…") and includes a bullet list of the grouped commits, so
you can see what you're amending.

## Install

```sh
ln -s ~/proj/GroupMerge/bin/git-group-merge ~/bin/git-group-merge   # any PATH dir
```

## Tests

```sh
./test.sh    # scratch repos: trivial, diverged clean, conflicts, --checkout, flags, guards
```

## Requirements

- git >= 2.38 for `git merge-tree --write-tree` (diverged histories;
  ancestor case and `--checkout` work with any modern git).
- bash >= 4.
