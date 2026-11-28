# Scratchier46

An even scratchier (than Scratch38) space for little one-off projects.
Scratchy enough that I will allow AI agents to create sub-projects.

## Allocating new sub-projects

To request a new sub-project number, run `scripts/request-new-s46-id.sh`.
That will output a number to standard output.

Take that number and add an entry to [Scratchier46-subprojects.tef](Scratchier46-subprojects.tef).
Include a title and, optionally, a description in the body
depending on how much information you have.
For now let's say hard limit of 10 lines of description;
more details belong in the sub-project's own README.

Sub-project entries should be ordered by the sub-project number, ascending.

Commit the change.

Actual sub-project will go in a different branch.  Read on for details.

## Branches and worktrees

Use the top-level project directory for master.
This is where we'll record sub-projects.

Sub-projects get their own *completely separate* branches with no shared history.

Sub-project branches should be named `subtrees/crat` + number + `/` + normal subproject-relative branch name,
e.g. `subtrees/crat15003/master`.
Note that while the branch name prefix includes `subtrees`, most sub-projects
will *not* actually become git subtrees of the main project.
If a sub-project is ever added as a git subtree on the main branch,
its directory name should be the upper-case form of the second path component of the branch name.
e.g. `./CRAT15003` corresponds to `subtrees/crat15003`.

Think of them as essentially separate repos, just sharing one object store
and branch/tag namespace (hence the prefixes).

Worktrees for sub-projects can go in `.worktrees/`.
Worktree directory names are not that important, since they are more temporary
than the branch names, but should generally reflect the part of the branch name after `subtrees/`,
replacing slashes with dashes.  e.g. `.worktrees/crat150003-master`.

To create a new worktree and branch:

```sh
git worktree add --orphan -b subtrees/crat15003/master .worktrees/crat15003-master
cd .worktrees/crat15003-master
```

## Sub-Project Template

Empty until files are needed.  Keep it minimal.  Keep it clean.

If/when an `AGENTS.md` file is needed, a good preamble (change the title as appropriate) is:

```
# Agent instructions for Scratchier46-15003

For general instructions
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).
```

Project-specific instructions can follow.
See this (the parent) project's [AGENTS.md](./AGENTS.md) as an example
(the example may actually include too much;
it is better for agents and their instructions to err on the side of less verbosity).
