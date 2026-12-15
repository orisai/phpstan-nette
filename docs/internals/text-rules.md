Maintainer documentation; the user-facing guide is ../README.md.

# Text rules

`make text` checks comments and docs against the rules below and fails on a violation the baseline
`tools/text/baseline.json` does not hold. The `Text` job of CI runs it on every push and pull request.

## Running it

- `make text [BASE=<rev>]` runs the check; the baseline is held to its version on `BASE`, by default the merge base
  with `origin/v1.x`.
- `TEXT_PRIVATE_WORDS=<file>` names a list of private names, one per line, `#` starting a comment line. Without it the
  `private-name` rule is skipped with a notice. The list is kept outside the repository.
- `make text-baseline` rewrites the baseline to the current violations.
- `make tests-tooling` runs the tests of the tool.

## The rules

- `comment-above-declaration`: a `//`, `#` or `/* */` comment directly above a class, function, method, property,
  constant or enum case. A directive (`phpcs:`, `@phpstan-`, `@codeCoverageIgnore`) passes.
- `summary-length`: more than two lines of docblock text before the first tag.
- `nullable-tag`: `?Type` in a PHPDoc tag.
- `date`, `commit-hash`, `task-number`, `history-word`, `empty-todo`: in PHP comments, Markdown, the Makefile and
  YAML, NEON, XML, INI and shell files.
- `absolute-path`, `scratch-path`, `private-name`: in every file, code included.
- `broken-link`: a relative link or anchor of a Markdown file that does not resolve.
- `unreachable-doc`: a doc of `docs/` that no chain of links from `README.md` reaches.

Each failure names the rule and how to fix it. Rules that need judgement (whether a summary says what, whether a
comment is needed) are left to review. A coverage mark without a reason fails the coverage check
([testing.md](testing.md#untestable-code)), not this one.

## The baseline

- An entry is `{"key": "<file>:<rule>#<hash>", "rule": "<rule>", "file": "<file>", "at": <line>}`. The hash is of the
  offending text with its whitespace collapsed: a moved line keeps its key, an edited one gets a new one. A repeated
  text of one file gets `~2`. `at` is informative only.
- The check fails on a violation the baseline lacks, on an entry no violation matches (remove it) and on an entry the
  base revision's baseline lacks: a violation is fixed, the baseline only shrinks.
- A `private-name` violation is never baselined.

## Configuration

`tools/text/config.json`: `paths` to scan, `exclude` (globs, `**` across directories), per-rule `exclude` under
`rules`, and `index` (the `roots` the links are followed from, the `docs` that must be reached). In a git work tree
only the files git tracks or would add are read. Test fixtures are excluded from the form rules and dates, as they are
input whose comments and line numbers the tests pin.

## The tool

`tools/text/` is the same in orisai/phpstan-trace, orisai/phpstan-nette and orisai/phpstan-spaghetti, except
`config.json` and `baseline.json`; a change goes to all three. It needs no dependency and runs on PHP 7.4.
