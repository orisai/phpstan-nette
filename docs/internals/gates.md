Maintainer documentation; the user-facing guide is ../README.md.

# Gates

`make gates` runs every check CI would run on the committed state of the code and records the results; `make gates-check`
says whether a commit has a complete green record. A reviewer checks the record instead of running everything again.

## Use

```sh
make gates          # run the gates on HEAD and record them (refuses a dirty working tree)
make gates-check    # is the record of HEAD complete and green? exit 0 only then
make gates-check REV=<rev>
make gates-missing  # run only the gates the record of HEAD lacks, failed or that are stale
make gates SET=local          # the same for the gates of one set only; also gates-missing and gates-check
```

`make gates` prints one line per gate, `name exit=N duration`, with `(recorded)` for a result the record of the tree
already has and `(reused from <tree>)` for a result taken from another tree. It runs every gate even after one fails and
exits non-zero if any failed. `make gates-check` prints per gate `ok`, `FAILED (exit N, <log>)`, `MISSING`,
`STALE (inputs changed: <what>)` or `DIRTY`, and exits 0 only if every gate is `ok` and, for HEAD, the working tree is
clean.

A full run takes about 30 minutes: the tests about 3.5 minutes on each PHP 8.4 and 8.5 profile and 5.5–6.5 minutes on
each PHP 7.4 profile. One call stops starting gates when the next one, by its last recorded duration, would end past 540 s
(`GATES_BUDGET`) and exits 2; `make gates` again continues where it stopped, so a full run is four calls.

A reviewer: `make gates-check`. Exit 0 – nothing to run. Otherwise `make gates-missing` runs what the check named and
records it next to the rest; `make gates-check` again. To distrust a record and run everything: `make gates REUSE=0`.

## Sets

A gate can be in named sets: `sets <name>...` after its `gate` line in `tools/gates/config.sh`. `SET=<name>` (the
environment variable `GATES_SET` of `gates.sh`) restricts `make gates`, `make gates-missing` and `make gates-check` to
the gates of that set; an unknown set exits 64. The first line then says `set <name> only (N of M gates)`, so a green
check of a set is never read as a full one; a full `make gates-check` still reports the other gates `MISSING`. The
records are the same: a set run adds its gates to the record of the tree, and a later full run reuses them.

This library has one set, `local`: `tooling`, `shellcheck`, `cs`, `lint`, `lint-8.5`, `phpstan`, `tests` and
`tests-lowest` — the highest and the lowest dependency sets, about 9 minutes. Locally `make gates SET=local` is the
routine; the other profiles are verified on CI after a push and run locally only to investigate a failure or when a
change is specific to them (the Latte 2 or 3.0 directories, nette/application 3.1/3.2 behaviour, PHP 7.4 syntax beyond
what `lint` covers).

## The gates

In order (`tools/gates/config.sh`), each a `make` target with `LOGICAL_CORES=16`, outside a coding agent's environment
(`CLAUDECODE`, `AI_AGENT` unset):

- `tooling` (`make tests-tooling`, the shell tests of this tooling) and `shellcheck`
- `cs` and `phpstan` on PHP 8.4, `lint` (`php7.4 -l` over `src/`) and `lint-8.5`
- `phpstan-<profile>` for `latte2`, `latte2-nette32`, `latte30` on PHP 8.4
- `tests` and `tests-<profile>` for `latte2`, `latte2-nette32`, `latte30` on PHP 8.4, `php74` and `lowest` on PHP 7.4,
  `php-next` on PHP 8.5

CI runs more: lint and `php-next` on PHP 8.6 too (not installed here), the primary tests on PHP 8.3 (installed here,
but the primary `vendor/` is resolved for PHP 8.4: run on 8.3 the tests end in 487 errors and 94 failures, mostly
spawned analyses that cannot run, so a local 8.3 gate needs a profile of its own) and with coverage
(`make coverage`, merged and checked by the job `Coverage gaps`, [coverage-gaps.md](coverage-gaps.md)), the Latte 2 profiles' static analysis on PHP 8.3, and the corpus jobs, which install the
versions the corpus manifests record (`make corpus-install`); locally the corpus test runs inside `tests` over the
harvested corpus in `var/corpus` (an input of the tests gates).

The profiles must be installed (`make profile`, [README](README.md#running-the-gates)).

## The record

`var/gates/<tree>/`, keyed by `git rev-parse HEAD^{tree}`: a record is valid for exactly that content, whatever commit
carries it. `summary` lists the commits and runs (mode, load, CPUs); `<gate>.rec` holds the command, exit code, start,
end, duration, the inputs hash and the `in=` lines it is computed from; `<gate>.log` the full output. The records of the
last 20 trees are kept.

## Inputs and reuse

Each gate declares what its result depends on: tracked paths, files Git does not track (the composer files and locks of
the profile, `tools/tally/composer.lock` for PHPStan, the harvested corpus's `manifest-source.json` for the tests), and
tool versions (`php -v`, the profile's PHPStan). The hash is content-addressed, so it does not depend on mtimes. The
tests read `docs/README.md` (the configuration reference is checked against it), so it is an input of the tests; the
rest of `docs/` and `CHANGELOG.md` are inputs of no gate.

On a tree without a result for a gate, `make gates` reuses a green, clean result of the same gate with the same inputs
hash from any kept record, so a docs-only commit costs seconds. `REUSE=0` turns reuse off. `STALE` in
`make gates-check` means an untracked input or a tool version changed since the run.

## Cold results

Before each gate it runs, `make gates` deletes `var/tools` (the PHPStan, PHPUnit and PHP_CodeSniffer caches, the test
containers' fixtures), `var/tmp` and `var/tests/containers` (the PHPStan test containers `make tests` keeps), and runs
the gate with `TMPDIR` set to the emptied `var/tmp/gates`, so the test containers start cold. The shared
`/tmp/phpstan-tests` is neither used nor cleared: other checkouts' tests may be using it.

## Dirty trees

`make gates` refuses a working tree with changes or untracked files that are not ignored. With `ALLOW_DIRTY=1` it runs
everything without reuse and marks the results dirty; they are never reused or accepted.

## Porting

`tools/gates/gates.sh` and `tools/gates/tests.sh` are generic and identical to those of
`orisai/phpstan-spaghetti`; only `tools/gates/config.sh` is this library's.
