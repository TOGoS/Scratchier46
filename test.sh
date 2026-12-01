#!/usr/bin/env bash
# Test suite for git-group-merge. Usage: ./test.sh
# Every scenario runs in a throwaway repo under $scratch.
set -u
export GIT_CONFIG_NOSYSTEM=1
export PATH="$(cd "$(dirname "$0")" && pwd)/bin:$PATH"

scratch=$(mktemp -d)
trap 'rm -rf "$scratch"' EXIT
pass=0 fail=0
ok()    { pass=$((pass+1)); echo "ok       $1"; }
notok() { fail=$((fail+1)); echo "NOT OK   $1"; }
eq()    { if [[ "$2" == "$3" ]]; then ok "$1"; else notok "$1 — got [$2] want [$3]"; fi; }
contains() { if grep -q "$2" <<<"$3"; then ok "$1"; else notok "$1 — [$2] not in: $3"; fi; }

newrepo() { # newrepo <dir> [n-commits]
	local d=$scratch/$1 n=${2:-5}
	mkdir -p "$d" && cd "$d"
	git init -q -b main . && git config user.email t@t && git config user.name T
	local i
	for i in $(seq 1 "$n"); do echo "$i" > "f$i"; git add .; git commit -qm "commit $i"; done
}

echo "== trivial: B ancestor of H =="
newrepo trivial
B=$(git rev-parse HEAD~2); H=$(git rev-parse HEAD)
out=$(git group-merge HEAD~2)
eq "parents are (B,H)" "$(git log -1 --format='%P' HEAD)" "$B $H"
eq "tree is H's tree" "$(git rev-parse HEAD^{tree})" "$(git rev-parse $H^{tree})"
eq "content identical to H" "$(git diff --name-only $H HEAD | wc -l | tr -d ' ')" "0"
eq "worktree clean after" "$(git status --porcelain)" ""
eq "first-parent history is tidy" "$(git log --first-parent --oneline | wc -l | tr -d ' ')" "4"
contains "reflog mentions it" "group-merge" "$(git reflog -1)"
contains "default message lists grouped commits" "commit 4" "$(git log -1 --format=%B)"
git commit -q --amend -m "final message"
eq "amend changed only message" "$(git log -1 --format='%s')" "final message"
eq "amend kept parents" "$(git log -1 --format='%P')" "$B $H"
eq "amend kept tree" "$(git rev-parse HEAD^{tree})" "$(git rev-parse $H^{tree})"

echo "== -n / -m / -F / -H =="
newrepo flags
B=$(git rev-parse HEAD~2); H=$(git rev-parse HEAD)
before=$(git rev-parse main)
C=$(git group-merge -n "$B" "$H" -m "single")
eq "-n printed the commit type" "$(git cat-file -t "$C")" "commit"
eq "-n left the branch alone" "$(git rev-parse main)" "$before"
eq "-m sets the subject" "$(git log -1 --format='%s' "$C")" "single"
C=$(git group-merge -n "$B" "$H" -m l1 -m l2)
eq "repeated -m joins with blank line" "$(git log -1 --format='%B' "$C" | head -3 | tr '\n' '|')" "l1||l2|"
printf 'from file\n' > msg.txt
eq "-F file" "$(git log -1 --format='%s' "$(git group-merge -n "$B" "$H" -F msg.txt)")" "from file"
eq "-F - stdin" "$(git group-merge -n "$B" "$H" -F - < msg.txt | xargs -I{} git log -1 --format=%s {})" "from file"
C=$(git group-merge -n -H "$H" "$B")
eq "-H flag + B as positional" "$(git log -1 --format='%P' "$C")" "$B $H"

echo "== guards =="
newrepo guards 5
B=$(git rev-parse HEAD~2); H=$(git rev-parse HEAD)
err=$(git group-merge "$H" "$B" 2>&1); eq "H inside B rejected (rc)" "$?" "1"
contains "already-contained message" "already contained" "$err"
contains "already-up-to-date hint" "Already up to date" "$err"
err=$(git group-merge "$B" "$B" 2>&1); contains "B==H rejected" "same commit" "$err"
err=$(git group-merge "$B" nosuchrev 2>&1); contains "bad rev rejected" "not a valid commit" "$err"
err=$(git group-merge -n "$B" -m x -F /dev/null 2>&1); contains "-m and -F are exclusive" "mutually exclusive" "$err"
(cd "$scratch" && err=$(git group-merge HEAD 2>&1); contains "outside a repo" "not a git repository" "$err")
git checkout -q "$B" && echo dirty > f1 && git add f1
err=$(git group-merge "$B~1" --checkout 2>&1 || true); contains "--checkout requires clean tree" "clean index and working tree" "$err"

echo "== diverged, clean: real merge without checkout =="
newrepo diverge 3            # c1 c2 c3
git checkout -q -b side      # branch off c3
echo side > s; git add .; git commit -qm "side work"
git checkout -q main
echo main > m; git add .; git commit -qm "main work"
B=$(git rev-parse HEAD); H=$(git rev-parse side)   # B is NOT an ancestor of H
git group-merge "$B" side > /dev/null
eq "parents are (B,H)" "$(git log -1 --format='%P' HEAD)" "$B $H"
eq "tree matches git merge-tree" "$(git rev-parse HEAD^{tree})" "$(git merge-tree --write-tree "$B" "$H")"
eq "merged both sides' files in worktree" "$(cat s; cat m)" "side
main"
eq "worktree clean after auto-sync" "$(git status --porcelain)" ""
eq "side commits hidden from first-parent" "$(git log --first-parent --oneline | wc -l | tr -d ' ')" "5"
contains "branch message uses 'branch'" "Merge branch 'side'" "$(git log -1 --format=%B)"

echo "== diverged, conflicting =="
newrepo conflict 3
git checkout -q -b side
echo conflict-1 > shared; git add .; git commit -qm "side touch"
git checkout -q main
echo conflict-2 > shared; git add shared; git commit -qm "main touch"
B=$(git rev-parse HEAD); H=$(git rev-parse side)   # diverged at c3
before=$(git rev-parse main)
err=$(git group-merge "$B" side 2>&1); rc=$?
eq "conflicting merge refused (rc)" "$rc" "1"
contains "checkout message" "Can't do this without a checkout" "$err"
contains "names the conflicted path" "shared" "$err"
eq "nothing moved: branch intact" "$(git rev-parse main)" "$before"
eq "nothing moved: worktree intact" "$(cat shared)" "conflict-2"
[[ -e "$(git rev-parse --absolute-git-dir)/MERGE_HEAD" ]] && notok "no merge state left behind" || ok "no merge state left behind"

git group-merge "$B" side --checkout > /dev/null 2>&1 || true
[[ -e "$(git rev-parse --absolute-git-dir)/MERGE_HEAD" ]] && ok "--checkout leaves merge state" || notok "--checkout leaves merge state"
contains "conflict markers in worktree" "<<<<<<<" "$(cat shared)"
echo resolved > shared && git add shared && git commit -q --no-edit
eq "resolved: parents are (B,H)" "$(git log -1 --format='%P' HEAD)" "$B $H"
eq "resolved: worktree clean" "$(git status --porcelain)" ""

echo "== dirty worktree is preserved =="
newrepo dirty
B=$(git rev-parse HEAD~2); H=$(git rev-parse HEAD)
echo keepme > newfile; echo edit >> f1
git group-merge "$B" > /dev/null
eq "parents moved anyway" "$(git log -1 --format='%P' HEAD)" "$B $H"
eq "untracked file kept" "$(cat newfile)" "keepme"
eq "modified file kept" "$(tail -1 f1)" "edit"

echo "== detached HEAD =="
newrepo detach
B=$(git rev-parse HEAD~2); H=$(git rev-parse HEAD)
git checkout -q --detach "$H"
git group-merge "$B" -m "detached squash" > /dev/null
eq "parents" "$(git log -1 --format='%P' HEAD)" "$B $H"
if git symbolic-ref -q HEAD; then notok "still detached"; else ok "still detached"; fi

echo; echo "passed: $pass, failed: $fail"
exit "$fail"
