Maintainer documentation; the user-facing guide is ../README.md.

# Invalidation

How to keep a warm run equal to a cold one ([design rulings](design-rulings.md#caching)). The mechanisms each area uses
are in [result-cache dependency tracking](README.md#result-cache-dependency-tracking) and the
[edit and invalidation matrix](README.md#edit-and-invalidation-matrix); this page is the doctrine behind them.

## The defect class

The recurring bug of these extensions is cross-file state consumed during per-file analysis, where a change, an
addition or a removal in another file does not invalidate the consumer. Latte hit it three times before it was audited
systematically (the template factory default, the discovery configuration salt, orphan aggregation), and the
extraction of the library found two more configuration-dependent cached facts (the discovery fact suppression and the
`firstPartyPaths` of `PhpFactsCache`).

## Where an input goes

- A **per-file** input — what one analysed file read from another — is a dependency edge of that file: a file
  dependency, or a `trackValueDependency()` key a `ResultCacheValueExtension` values. Edges must be complete and
  direct: PHPStan computes the dependent set once at the start of a run, so a dependency of a dependency does not
  cascade within the run ([engine behaviour](phpstan-engine.md#result-cache)).
- An **analysis-wide** input (an option, a vendor version, a harvest salt) is a value key every consumer tracks, as
  the `harvest` and `templateFactory` values of `LatteTemplateValueExtension` are. No input discards the whole result
  cache any more; config parameters are part of PHPStan's own result-cache metadata.
- A **whole-project** property computed per file is the smell. The fix is usually the aggregate stage: a
  `Rule<CollectedDataNode>`, which `AnalyserResultFinalizer` runs after the result cache is restored and saved, as
  shipmonk's `DeadCodeRule` and `LatteTemplateGraphRule` do. Such a rule must track `RerunValueExtension`
  ([workarounds](phpstan-workarounds.md#collecteddatanode-rules-must-never-be-reused)).
- A **persisted fact** (the Forms shape store, `PhpFactsCache`, the Latte analysis cache) carries in its key or
  envelope every option it depends on and a salt over every file the code computing it can load. A fact computed
  with PHPStan's scope (the template value types of `ScopeValueTyper`) also carries `PhpstanConfigSalt`, the files
  PHPStan's dependency resolution records for the pass and the values extensions declared through
  `DependencyTracker` (`ValueDependencyLog`, re-asked through `ValueDependencyCollector::getExtension()`):
  `ScopeTypedValueInvalidationTest`.
  `CodeVersionSaltReachTest` derives the areas each code-version salt (`LatteCodeVersion`, `FormsCodeVersion`,
  `LatteFormsCodeVersion`) can reach from the class references in `src/` and fails on one the salt leaves out; a new
  `*CodeVersion` class must join it. A collaborator the DI configuration hands in is reached by no class reference:
  its identity joins the store's key itself (the scope typer of the forms trace, `ScopeValueTyper::codeVersion()` and `PhpstanConfigSalt`; the
  harvested engine of the template facts, `LatteVersionAdapter::factsSalt()`).

The persisted stores and their keys (2026-11-29):

| Store | Key or envelope | Validated against |
| --- | --- | --- |
| `FormShapeCache` (`%tmpDir%/form-shape-cache`) | `FormsCodeVersion` (code, default container class, `paths`, PHPStan version), traced first-party paths, early terminating calls, body models, include resolvers, catalogs, the scope typer (its code, `PhpstanConfigSalt`) | recorded files and values per entry |
| `PhpFactsCache`, `ScopeValueTyper` passes (`LatteAnalysisCache`) | `LatteCodeVersion`, format, `PhpstanConfigSalt` | recorded files, values (`ValueDependencyLog`, `EventHandlerValues`) |
| Latte compile results (`LatteAnalysisCache`) | `LatteCodeVersion`, source, class, harvest and discovery salts, family | — |
| Template facts, Latte-forms sites (`LatteAnalysisCache`) | `LatteCodeVersion` (and `LatteFormsCodeVersion`), source, family, harvested engine | — |
| `ChildAnswerStore`, `ResolvedAppendStore` (PHPStan's cache) | format, `ComponentTracingCodeVersion`, `PhpstanConfigSalt` | file hashes, classes found absent |
| `ComponentAddIndex`, `TypedAddsCollector`, `EventAppendIndex` (PHPStan's cache) | format, `ComponentTracingCodeVersion`, PHP version and PHP's by-reference functions, body models | file content |
| `CallInjectsIndex` (PHPStan's cache) | format, code of `Dic/Inject`, PHP version | file content |
| `TokenFactsStore` (`%tmpDir%/orisai-trace/token-facts`) | format, running PHP version, code of `Support` | file content |

The discovery store and the narrowing store are outputs a run writes, not memos: the discovery store is rebuilt from
`PhpFactsCache`'s facts, the narrowing store converges to its fixpoint ([latte.md](latte.md#one-run-capture-lag-and-convergence)).

## Scenario template

For every cross-file input, add, change and **remove** a definition in file X, then check that every consumer in
file Y is analysed again on a warm run and reports what a cold run reports. Removal is the least tested direction: a
vanishing entry often leaves a stale artifact behind instead of changing a hash.

- Probe in a scratch project (`ScratchProject` in the tests). A probe on a consumer's tree runs in a copy whose vendor
  directory is hardlinked, never symlinked.
- Compare the full `file :: identifier` error sets, not exit codes, and state which files the warm run analysed
  (`AnalysisRun::getAnalysedFiles()`).
- Deleting `resultCache.php` alone does not show a stale persisted answer, so a test states the settled error set.

The Forms, DI and Latte inputs are covered by the invalidation matrices (`FormsInvalidationMatrixCase`,
`DicInvalidationMatrixCase`, `LatteInvalidationMatrixCase`). The component attachment rule reads the bodies of other
files through the tracing core and records each first-party file it read as a file dependency; nothing of it is
persisted. `AttachmentInvalidationTest` edits a callee's body in another file and checks that the caller alone is
re-analysed and reports what a cold run reports; the remaining directions are in [follow-ups](follow-ups.md).
