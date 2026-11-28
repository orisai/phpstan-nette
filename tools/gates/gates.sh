#!/usr/bin/env bash
# Usage: tools/gates/gates.sh run | check [<rev>]
# Environment: ALLOW_DIRTY=1, REUSE=0, ONLY_MISSING=1, GATES_SET, GATES_CONFIG, GATES_DIR, GATES_KEEP, GATES_BUDGET, GATES_SIBLINGS
set -u

root=$(git rev-parse --show-toplevel) || exit 1
cd "$root" || exit 1

keep=20
tmpdir=var/tmp/gates
clean=()
siblings=()

gate_names=()
declare -A gate_command=() gate_inputs=() gate_untracked=() gate_tools=() gate_sibling=() gate_sets=()
current=

gate() {
	current=$1
	gate_names+=("$1")
	gate_command[$1]=$2
	gate_inputs[$1]=
	gate_untracked[$1]=
	gate_tools[$1]=
	gate_sibling[$1]=0
	gate_sets[$1]=' '
}

inputs() {
	gate_inputs[$current]+=" $*"
}

untracked() {
	gate_untracked[$current]+=" $*"
}

tool() {
	gate_tools[$current]+="$1"$'\n'
}

sibling() {
	gate_sibling[$current]=1
}

sets() {
	gate_sets[$current]+="$* "
}

# shellcheck source=config.sh
. "${GATES_CONFIG:-tools/gates/config.sh}" || exit 1

all_gates=${#gate_names[@]}
selected=${GATES_SET:-}
if [ -n "$selected" ]; then
	in_set=()
	for name in "${gate_names[@]}"; do
		[[ ${gate_sets[$name]} == *" $selected "* ]] && in_set+=("$name")
	done
	if [ "${#in_set[@]}" = 0 ]; then
		echo "No gate is in the set \"$selected\"." >&2
		exit 64
	fi
	gate_names=("${in_set[@]}")
fi

# The part of the first line that says the run or check covers a set only.
scope() {
	[ -z "$selected" ] || printf ', set %s only (%d of %d gates)' "$selected" "${#gate_names[@]}" "$all_gates"
}

dir=${GATES_DIR:-var/gates}
keep=${GATES_KEEP:-$keep}
budget=${GATES_BUDGET:-540}
if [ -n "${GATES_SIBLINGS+x}" ]; then
	read -r -a siblings <<< "$GATES_SIBLINGS"
fi

declare -A tool_cache=() sibling_cache=()

iso_now() {
	date -u +%Y-%m-%dT%H:%M:%SZ
}

human() {
	if [ "$1" -ge 60 ]; then
		printf '%dm%02ds' $(($1 / 60)) $(($1 % 60))
	else
		printf '%ds' "$1"
	fi
}

field() {
	sed -n "s/^$1=//p" "$2" | head -n 1
}

tree_dirty() {
	[ -n "$(git -C "$1" --no-optional-locks status --porcelain --untracked-files=normal)" ]
}

tool_version() {
	if [ -z "${tool_cache[$1]+x}" ]; then
		tool_cache[$1]=$(XDEBUG_MODE=off bash -c "$1" 2>&1 < /dev/null | head -n 1)
	fi
	printf '%s' "${tool_cache[$1]}"
}

sibling_state() {
	if [ -z "${sibling_cache[$1]+x}" ]; then
		local state
		if ! state=$(git -C "$1" rev-parse --verify --quiet 'HEAD^{tree}'); then
			state=missing
		elif tree_dirty "$1"; then
			state="$state dirty $({
				git -C "$1" --no-optional-locks status --porcelain --untracked-files=normal
				git -C "$1" --no-optional-locks diff HEAD --binary
				git -C "$1" ls-files -z --others --exclude-standard | xargs -0 -r git -C "$1" hash-object --
			} | git hash-object --stdin)"
		else
			state="$state clean"
		fi
		sibling_cache[$1]=$state
	fi
	printf '%s' "${sibling_cache[$1]}"
}

# The lines the inputs hash of a gate is computed from, for the tree of a revision.
inputs_lines() {
	local name=$1 rev=$2 path line s paths
	printf 'command %s\n' "${gate_command[$name]}"
	read -r -a paths <<< "${gate_inputs[$name]}"
	if [ "${#paths[@]}" -gt 0 ]; then
		printf 'tracked %s\n' "$(git ls-tree -r "$rev" -- "${paths[@]}" | git hash-object --stdin)"
	fi
	read -r -a paths <<< "${gate_untracked[$name]}"
	for path in "${paths[@]}"; do
		if [ -f "$path" ]; then
			printf 'untracked %s %s\n' "$path" "$(git hash-object --no-filters -- "$path")"
		else
			printf 'untracked %s missing\n' "$path"
		fi
	done
	while IFS= read -r line; do
		[ -n "$line" ] && printf 'tool %s => %s\n' "$line" "$(tool_version "$line")"
	done <<< "${gate_tools[$name]}"
	if [ "${gate_sibling[$name]}" = 1 ]; then
		for s in "${siblings[@]}"; do
			printf 'sibling %s %s\n' "$s" "$(sibling_state "$s")"
		done
	fi
}

sibling_dirty_in() {
	grep -q '^sibling .* dirty ' <<< "$1" && echo 1 || echo 0
}

hash_lines() {
	printf '%s\n' "$1" | git hash-object --stdin
}

# A green, clean record of the gate with the inputs hash, preferring the given tree.
find_reusable() {
	local name=$1 hash=$2 prefer=$3 file
	for file in "$dir/$prefer/$name.rec" "$dir"/*/"$name.rec"; do
		[ -f "$file" ] || continue
		[ "$(field inputs "$file")" = "$hash" ] || continue
		[ "$(field exit "$file")" = 0 ] || continue
		[ "$(field dirty "$file")" = 0 ] || continue
		printf '%s\n' "$file"
		return 0
	done
	return 1
}

# The duration of the last run of the gate in any record, 0 when unknown.
estimate() {
	local file
	file=$(ls -1t "$dir"/*/"$1.rec" 2> /dev/null | head -n 1)
	if [ -n "$file" ]; then
		field duration "$file" | tr -d s
	else
		echo 0
	fi
}

write_record() {
	local file=$1
	shift
	printf '%s\n' "$@" > "$file.tmp" && mv "$file.tmp" "$file"
}

prune() {
	local n=0 summary
	while IFS= read -r summary; do
		n=$((n + 1))
		if [ "$n" -gt "$keep" ]; then
			rm -rf -- "${summary%/summary}"
		fi
	done < <(ls -1t "$dir"/*/summary 2> /dev/null)
}

clear_caches() {
	local path
	for path in "${clean[@]}" "$tmpdir"; do
		case "$path" in
			'' | /* | *..*) echo "Refusing to clear \"$path\", paths are relative to the repository." >&2; exit 1 ;;
		esac
		if ! rm -rf -- "${root:?}/$path"; then
			echo "Could not clear \"$path\": a process may still be writing there." >&2
			exit 1
		fi
	done
	mkdir -p "$root/$tmpdir"
}

run_gate() {
	local name=$1 record=$2 lines=$3 hash=$4 dirty=$5 commit=$6
	local log="$record/$name.log" start end start_iso exit_code
	clear_caches
	start_iso=$(iso_now)
	start=$(date +%s)
	env -u MAKEFLAGS -u MAKELEVEL -u MFLAGS TMPDIR="$root/$tmpdir" bash -c "${gate_command[$name]}" > "$log" 2>&1 < /dev/null
	exit_code=$?
	end=$(date +%s)
	local in=() line
	while IFS= read -r line; do
		in+=("in=$line")
	done <<< "$lines"
	write_record "$record/$name.rec" \
		"gate=$name" \
		"command=${gate_command[$name]}" \
		"exit=$exit_code" \
		"start=$start_iso" \
		"end=$(iso_now)" \
		"duration=$((end - start))s" \
		"log=$log" \
		"commit=$commit" \
		"dirty=$dirty" \
		"sibling_dirty=$(sibling_dirty_in "$lines")" \
		"inputs=$hash" \
		"${in[@]}"
	printf '%s exit=%s %s\n' "$name" "$exit_code" "$(human $((end - start)))"
	return "$exit_code"
}

reuse_gate() {
	local name=$1 record=$2 source=$3 commit=$4
	local from
	from=$(field reused_from "$source")
	[ -n "$from" ] || from=$(basename "$(dirname "$source")")
	cp -- "$(dirname "$source")/$name.log" "$record/$name.log.tmp" && mv "$record/$name.log.tmp" "$record/$name.log"
	{
		echo "reused_from=$from"
		echo "reused_at=$(iso_now)"
		grep -v -e '^reused_from=' -e '^reused_at=' -e '^log=' -e '^commit=' "$source"
		echo "log=$record/$name.log"
		echo "commit=$commit"
	} > "$record/$name.rec.tmp" && mv "$record/$name.rec.tmp" "$record/$name.rec"
	printf '%s exit=0 %s (reused from %s)\n' "$name" "$(field duration "$source")" "$from"
}

cmd_run() {
	local status dirty=0
	status=$(git --no-optional-locks status --porcelain --untracked-files=normal)
	if [ -n "$status" ]; then
		if [ "${ALLOW_DIRTY:-0}" != 1 ]; then
			echo "The working tree is dirty, commit the changes or run with ALLOW_DIRTY=1 (the record is then never accepted):"
			printf '%s\n' "$status"
			return 1
		fi
		dirty=1
	fi

	local tree commit record
	tree=$(git rev-parse 'HEAD^{tree}') || return 1
	commit=$(git rev-parse HEAD)
	record="$dir/$tree"
	mkdir -p "$record"

	declare -A lines=() hashes=()
	local name recorded=0 missing=0 file
	for name in "${gate_names[@]}"; do
		lines[$name]=$(inputs_lines "$name" HEAD)
		hashes[$name]=$(hash_lines "${lines[$name]}")
		file="$record/$name.rec"
		if [ -f "$file" ] && [ "$(field dirty "$file")" = 0 ] && [ "$(field inputs "$file")" = "${hashes[$name]}" ]; then
			recorded=$((recorded + 1))
		else
			missing=$((missing + 1))
		fi
	done

	local mode=full
	if [ "$dirty" = 1 ]; then
		mode=dirty
	elif [ "${ONLY_MISSING:-0}" = 1 ]; then
		mode=missing
	elif [ "$recorded" -gt 0 ] && [ "$missing" -gt 0 ]; then
		mode=resume
	fi

	local load
	load=$(cut -d ' ' -f 1-3 /proc/loadavg 2> /dev/null || echo unknown)
	[ -f "$record/summary" ] || printf 'tree=%s\n' "$tree" > "$record/summary"
	grep -qx "commit=$commit" "$record/summary" || echo "commit=$commit" >> "$record/summary"
	echo "run=$(iso_now) commit=$commit mode=$mode${selected:+ set=$selected} dirty=$dirty load=$load cpus=$(nproc)" >> "$record/summary"
	echo "Gates of tree $tree (commit $commit)$(scope), $mode run, load $load"

	local started failed=0 incomplete=() executed=0 source exit_code
	started=$(date +%s)
	for name in "${gate_names[@]}"; do
		file="$record/$name.rec"
		if [ "$mode" = resume ] || [ "$mode" = missing ]; then
			if [ -f "$file" ] && [ "$(field dirty "$file")" = 0 ] && [ "$(field inputs "$file")" = "${hashes[$name]}" ]; then
				exit_code=$(field exit "$file")
				if [ "$mode" = resume ] || [ "$exit_code" = 0 ]; then
					printf '%s exit=%s %s (recorded)\n' "$name" "$exit_code" "$(field duration "$file")"
					[ "$exit_code" = 0 ] || failed=1
					continue
				fi
			fi
		fi

		if [ "$mode" != dirty ] && [ "${REUSE:-1}" != 0 ] && [ "$(sibling_dirty_in "${lines[$name]}")" = 0 ] \
			&& source=$(find_reusable "$name" "${hashes[$name]}" "$tree"); then
			if [ "$source" = "$file" ]; then
				printf '%s exit=0 %s (recorded)\n' "$name" "$(field duration "$file")"
			else
				reuse_gate "$name" "$record" "$source" "$commit"
			fi
			continue
		fi

		if [ "$executed" -gt 0 ] && [ $(($(date +%s) - started + $(estimate "$name"))) -gt "$budget" ]; then
			incomplete+=("$name")
			continue
		fi

		executed=$((executed + 1))
		run_gate "$name" "$record" "${lines[$name]}" "${hashes[$name]}" "$dirty" "$commit" || failed=1
	done

	prune

	if [ "${#incomplete[@]}" -gt 0 ]; then
		echo "Not started within the ${budget}s budget: ${incomplete[*]}. Run the same command again to continue."
	fi
	echo "Record: $record"
	[ "$failed" = 0 ] || return 1
	[ "${#incomplete[@]}" = 0 ] || return 2
	return 0
}

first_difference() {
	local recorded=$1 now=$2 line
	while IFS= read -r line; do
		if ! grep -qxF -- "$line" <<< "$now"; then
			printf '%s' "${line%% *}"
			case "$line" in
				untracked* | sibling*) line=${line#* }; printf ' %s' "${line%% *}" ;;
				tool*) line=${line#tool }; printf ' %s' "${line%% => *}" ;;
			esac
			return
		fi
	done <<< "$recorded"
	printf 'inputs'
}

cmd_check() {
	local rev=${1:-HEAD} tree commit record rc=0 name
	commit=$(git rev-parse --verify --quiet "$rev^{commit}") || { echo "Unknown revision \"$rev\"."; return 1; }
	tree=$(git rev-parse "$commit^{tree}")
	record="$dir/$tree"
	echo "Gates of tree $tree (commit $commit)$(scope)"
	local width=10
	for name in "${gate_names[@]}"; do
		[ "${#name}" -le "$width" ] || width=${#name}
	done

	if [ "$commit" = "$(git rev-parse HEAD)" ]; then
		if tree_dirty .; then
			printf '%-*s %s\n' "$width" '(worktree)' 'DIRTY (uncommitted changes, the record is not for them)'
			rc=1
		fi
	fi

	local file lines hash state recorded
	for name in "${gate_names[@]}"; do
		file="$record/$name.rec"
		if [ ! -f "$file" ]; then
			state=MISSING
		elif [ "$(field dirty "$file")" != 0 ]; then
			state='DIRTY (recorded on a dirty tree with ALLOW_DIRTY=1)'
		elif [ "$(field sibling_dirty "$file")" != 0 ]; then
			state='STALE (sibling dirty at run, not reproducible)'
		else
			lines=$(inputs_lines "$name" "$commit")
			hash=$(hash_lines "$lines")
			if [ "$(field inputs "$file")" != "$hash" ]; then
				recorded=$(sed -n 's/^in=//p' "$file")
				state="STALE (inputs changed: $(first_difference "$recorded" "$lines"))"
			elif [ "$(field exit "$file")" != 0 ]; then
				state="FAILED (exit $(field exit "$file"), $(field log "$file"))"
			else
				state=ok
				if [ -n "$(field reused_from "$file")" ]; then
					state="ok (reused from $(field reused_from "$file"))"
				fi
				printf '%-*s %s\n' "$width" "$name" "$state"
				continue
			fi
		fi
		rc=1
		printf '%-*s %s\n' "$width" "$name" "$state"
	done
	return "$rc"
}

case "${1:-}" in
	run) cmd_run ;;
	check) cmd_check "${2:-}" ;;
	*) echo "Usage: $0 run | check [<rev>]" >&2; exit 64 ;;
esac
