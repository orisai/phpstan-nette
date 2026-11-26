#!/usr/bin/env bash
# Usage: tools/gates/tests.sh
# Drives tools/gates/gates.sh in temporary git repositories.
set -u

gates=$(cd "$(dirname "$0")" && pwd)/gates.sh
work=$(mktemp -d)
trap 'rm -rf -- "${work:?}"' EXIT

export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
export GIT_AUTHOR_NAME=Test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=Test GIT_COMMITTER_EMAIL=test@example.com
unset ALLOW_DIRTY REUSE ONLY_MISSING GATES_SET GATES_CONFIG GATES_DIR GATES_KEEP GATES_BUDGET MAKEFLAGS MAKELEVEL MFLAGS

failures=0
count=0
out=
code=0

pass() {
	count=$((count + 1))
	echo "ok $count - $1"
}

fail() {
	count=$((count + 1))
	failures=$((failures + 1))
	echo "not ok $count - $1"
	printf '%s\n' "$out" | sed 's/^/#   /'
}

# Runs gates.sh with arguments, keeps the output in $out and the exit code in $code.
g() {
	out=$("$gates" "$@" 2>&1)
	code=$?
}

expect_code() {
	if [ "$code" = "$1" ]; then pass "$2"; else fail "$2 (exit $code, expected $1)"; fi
}

expect_line() {
	if grep -qE -- "$1" <<< "$out"; then pass "$2"; else fail "$2 (no line matching: $1)"; fi
}

expect_no_line() {
	if grep -qE -- "$1" <<< "$out"; then fail "$2 (a line matches: $1)"; else pass "$2"; fi
}

commit() {
	git add -A && git commit -q -m "$1"
}

tree() {
	git rev-parse 'HEAD^{tree}'
}

# A project with gates code (src, sibling), style (style.cfg) and lock (an ignored lock file).
project() {
	local name=$1
	mkdir -p "$work/$name/tools/gates" "$work/$name/src" "$work/$name/docs"
	cd "$work/$name" || exit 1
	git init -q .
	printf '/var\n/lock.txt\n' > .gitignore
	cat > tools/gates/config.sh <<- 'EOF'
		keep=20
		clean=(var/cache)
		siblings=(../sibling)
		gate code 'echo code; test ! -e var/cache/seen && test ! -e src/fail && test -z "${FAIL_CODE:-}"; r=$?; mkdir -p var/cache; touch var/cache/seen; exit $r'
		inputs src
		sibling
		sets quick
		gate style 'echo style; test "$TMPDIR" = "$PWD/var/tmp/gates" && test -z "$(ls -A "$TMPDIR")"'
		inputs style.cfg
		gate lock 'echo lock'
		untracked lock.txt
		sets other quick
		tool 'echo tool-1.0'
	EOF
	if [ "${2:-}" = slow ]; then
		printf "gate slow 'sleep 2'\ninputs src\n" >> tools/gates/config.sh
		printf "gate after 'true'\ninputs src\n" >> tools/gates/config.sh
	fi
	echo one > src/a.php
	echo docs > docs/readme.md
	echo tabs > style.cfg
	echo 1 > lock.txt
	commit initial
}

sibling() {
	mkdir -p "$work/sibling"
	git -C "$work/sibling" init -q .
	echo 1 > "$work/sibling/a.php"
	git -C "$work/sibling" add -A && git -C "$work/sibling" commit -q -m initial
}

sibling
export GATES_SIBLINGS="$work/sibling"

project main

echo untracked > new.txt
g run
expect_code 1 'a dirty tree is refused'
expect_line '^\?\? new.txt' 'the refusal lists the changes'
if [ ! -e "var/gates/$(tree)" ]; then pass 'a refused run records nothing'; else fail 'a refused run records nothing'; fi

ALLOW_DIRTY=1 g run
expect_code 0 'ALLOW_DIRTY=1 runs the gates'
g check
expect_code 1 'a dirty record is not accepted'
expect_line '^code +DIRTY' 'the check names the dirty record'
rm new.txt

g run
expect_code 0 'all gates pass'
expect_line '^code exit=0 [0-9]+s$' 'one line per gate with its exit code and duration'
expect_line '^style exit=0 [0-9]+s$' 'the gate runs with a private, cleared TMPDIR'
first=$(tree)
if [ -f "var/gates/$first/summary" ] && [ -f "var/gates/$first/code.rec" ] && [ -f "var/gates/$first/code.log" ]; then
	pass 'the record is keyed by the tree of HEAD'
else
	fail 'the record is keyed by the tree of HEAD'
fi
if grep -qx "commit=$(git rev-parse HEAD)" "var/gates/$first/summary" && grep -q '^in=tool echo tool-1.0 => tool-1.0$' "var/gates/$first/lock.rec"; then
	pass 'the record names the commit and the tool versions'
else
	fail 'the record names the commit and the tool versions'
fi
g check
expect_code 0 'gates-check accepts a complete green record'

git commit -q --allow-empty -m 'same tree'
g check
expect_code 0 'another commit of the same tree has the record'

g run
expect_line '^code exit=0 .*\(recorded\)$' 'a complete green record is kept'

REUSE=0 g run
expect_line '^code exit=0 [0-9]+s$' 'REUSE=0 runs the gates again'

echo more > docs/readme.md
commit docs
g run
expect_code 0 'a docs-only commit passes'
expect_line "^code exit=0 .*\(reused from $first\)$" 'a docs-only commit reuses the gates'
expect_line "^style exit=0 .*\(reused from $first\)$" 'every gate is reused'
g check
expect_code 0 'a reused record is accepted'
expect_line "^code +ok \(reused from $first\)$" 'the check names the reused record'

echo spaces > style.cfg
commit style
g run
expect_line '^style exit=0 [0-9]+s$' 'a changed input runs its gate'
expect_line '^code exit=0 .*\(reused from' 'a gate the change is no input of is reused'

touch src/fail
commit failing
g run
expect_code 1 'a failing gate fails the run'
expect_line '^code exit=1 [0-9]+s$' 'the failing gate is reported'
expect_line '^lock exit=0' 'the gates after a failing one are recorded'
g check
expect_code 1 'gates-check rejects a failed record'
expect_line "^code +FAILED \(exit 1, var/gates/$(tree)/code.log\)$" 'gates-check names the exit code and the log'
failing=$(git rev-parse HEAD)

rm src/fail
echo two > src/a.php
commit fixed
g check
expect_code 1 'an unrecorded tree is rejected'
expect_line '^code +MISSING$' 'gates-check reports missing gates'
g check "$failing"
expect_line '^code +FAILED' 'gates-check checks another revision'
g check HEAD~2
expect_code 0 'an older green revision is accepted'

echo 2 > lock.txt
g check HEAD~2
expect_line '^lock +STALE \(inputs changed: untracked lock.txt\)$' 'a changed untracked input makes the gate stale'
expect_line '^code +ok' 'the other gates stay valid'
echo 1 > lock.txt

FAIL_CODE=1 g run
expect_code 1 'a gate fails on the environment'
g run
expect_line '^code exit=0 [0-9]+s$' 'a full run reruns the failed gate'
REUSE=0 FAIL_CODE=1 g run
ONLY_MISSING=1 g run
expect_code 0 'ONLY_MISSING=1 completes the record'
expect_line '^code exit=0 [0-9]+s$' 'ONLY_MISSING=1 reruns the failed gate'
expect_line '^style exit=0 .*\(recorded\)$' 'ONLY_MISSING=1 keeps the green gates'

echo 2 > "$work/sibling/a.php"
g run
expect_line '^code exit=0 [0-9]+s$' 'a dirty sibling runs the gate'
expect_line '^style exit=0 .*\(recorded\)$' 'a dirty sibling keeps the gates that do not depend on it'
if grep -qx 'sibling_dirty=1' "var/gates/$(tree)/code.rec"; then pass 'the record says sibling dirty'; else fail 'the record says sibling dirty'; fi
g check
expect_code 1 'a sibling-dirty record is not accepted'
expect_line '^code +STALE \(sibling dirty at run' 'the check names the dirty sibling'
g run
expect_line '^code exit=0 [0-9]+s$' 'a sibling-dirty record is never reused'
git -C "$work/sibling" commit -q -am change
g check
expect_line '^code +STALE' 'the sibling-dirty record stays rejected after the sibling commits'
g run
expect_line '^code exit=0 [0-9]+s$' 'a clean sibling at a new commit runs the gate'
g check
expect_code 0 'the record is accepted with a clean sibling'
echo 3 > "$work/sibling/a.php"
git -C "$work/sibling" commit -q -am again
g check
expect_line '^code +STALE \(inputs changed: sibling ' 'a new sibling commit makes the dependent gate stale'
expect_line '^style +ok' 'a new sibling commit keeps the other gates valid'
ONLY_MISSING=1 g run
expect_line '^code exit=0 [0-9]+s$' 'ONLY_MISSING=1 reruns the stale gate'
expect_line '^style exit=0 .*\(recorded\)$' 'ONLY_MISSING=1 keeps the valid gates'

for n in 1 2 3; do
	echo "$n" > src/b.php
	commit "prune $n"
	GATES_KEEP=2 g run
done
kept=$(find var/gates -mindepth 1 -maxdepth 1 -type d | wc -l)
if [ "$kept" = 2 ] && [ -d "var/gates/$(tree)" ]; then pass 'old records are pruned'; else fail "old records are pruned ($kept kept)"; fi

echo set > src/c.php
commit 'set'
GATES_SET=quick g run
expect_code 0 'a set runs'
expect_line '^Gates of tree [0-9a-f]+ \(commit [0-9a-f]+\), set quick only \(2 of 3 gates\), ' 'the run says it covers a set only'
expect_line '^code exit=0 [0-9]+s$' 'a gate of the set runs'
expect_line '^lock exit=0' 'a gate in several sets is in each'
expect_no_line '^style' 'a gate outside the set does not run'
GATES_SET=quick g check
expect_code 0 'the check of a set accepts the set green'
expect_line '^Gates of tree [0-9a-f]+ \(commit [0-9a-f]+\), set quick only \(2 of 3 gates\)$' 'the check says it covers a set only'
expect_no_line '^style' 'the check of a set leaves the other gates out'
g check
expect_code 1 'the full check still wants every gate'
expect_line '^style +MISSING$' 'the full check names the gate outside the set'
GATES_SET=other ONLY_MISSING=1 g run
expect_line '^lock exit=0 .*\(recorded\)$' 'ONLY_MISSING=1 within a set keeps its recorded gates'
expect_no_line '^code' 'ONLY_MISSING=1 within a set runs no other gate'
GATES_SET=none g check
expect_code 64 'an unknown set is refused'
expect_line 'No gate is in the set "none"' 'the refusal names the set'

project budget slow
GATES_BUDGET=1 g run
expect_code 2 'a run stops before the budget is exceeded'
expect_line '^slow exit=0' 'the gates within the budget run'
expect_line 'Not started within the 1s budget: after\.' 'the gates left are named'
GATES_BUDGET=1 g run
expect_code 0 'the next run continues'
expect_line '^slow exit=0 .*\(recorded\)$' 'the next run keeps the recorded gates'
expect_line '^after exit=0 [0-9]+s$' 'the next run runs the gates left'

echo "1..$count"
[ "$failures" = 0 ]
