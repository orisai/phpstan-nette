# Branch notes: warm-coordinator

## CHANGELOG

- Changed: a warm run no longer tokenises unchanged files: what a file's tokens say (the layout-free token digest the
  forms and component tree values compare, the class-likes it declares for the Latte discovery build, the names it
  mentions) is kept in `%tmpDir%/orisai-nette/token-facts` under the file's content hash.
- Changed: loading a PHP extension that changes no reflection (a profiler such as spx, a debugger) no longer discards
  the library's stores; only the extension versions selecting PHPStan's stubs and the internal symbols missing from
  the stubs that the configured paths mention are salted.

## follow-ups

- Warm coordinator, remaining library items after this branch (generated app `120 200 60 120 2000`, 8 processes,
  sampled at 1 ms, warm coordinator ≈2.8 s of samples, library ≈1.2 s):
  - PHPStan's `ClassResultCacheValueExtension` in `AnalyserResultFinalizer` → `getCollectedDataRuleValues()` parses
    files through `LatteRoutingParser` for the classes the `CollectedDataNode` rules that always rerun reflected
    (`LatteFormsRule` among them): 0.20–0.27 s on every warm run, the largest remaining item. A rule that reruns by
    `RerunValueExtension` still gets every found symbol's value computed after it ran, which nothing ever reads back.
  - The same files are hashed up to five times per run by separate memos: `RegistrationIndex::contentHash()` (twice
    per file, prime and build), `DependencyRecorder::hash()`, `ComponentAddIndex::entryOf()`, `SubclassUniverse`,
    and `FileHashes`: ≈0.10–0.15 s of `sha1_file`/`is_file` per warm run. Handing them the shared
    `orisai.nette.fileHashes` (per-process memo) would leave one hash per file.
  - `PhpFactsCache` envelope read path in the pre-analysis build: ≈0.18 s, of which reading and unserialising the
    ≈3,000 envelopes is only ≈35 ms; the rest is one-time loads (the DI container for the factory default, ≈20 ms)
    and the recorded value dependencies (`ValueDependencyLog::isCurrent()`, PHPStan's own class values and
    `EventHandlerValues` ≈60 ms), which `restore()` evaluates again with PHPStan's extension instances. An index of
    envelope digests would save at most the 35 ms; not done.
  - `LatteFormsRule` (finalizer, reads stored forms shapes through `TracedFormShapes::shapeOf()`) ≈0.1 s and the DIC
    value extensions (`DicUsageValueExtension` ≈0.1 s, `InjectionValueExtension` ≈0.09 s) are outside this area.
  - `ComponentAddIndex::runtime()` still salts with `get_loaded_extensions()` (component area): a profiler run
    discards the component adds index. It reads PHP's own functions by reflection for by-reference parameters, so the
    same `RuntimeOnlySymbols`-style salt (or the list of functions it actually reflects) would do.
- Worktree environment: the `vendor*` symlinks point at the main checkout, whose Composer autoloader maps
  `OriPhpstan\Nette\` and `Tests\OriPhpstan\Nette\` to the main checkout's `src/` and `tests/`. In a worktree, the
  unit tests, `make phpstan` and spawned analyses therefore load the MAIN checkout's classes; a class new on the
  branch is "not found". Locally this branch prepended its own `src/`/`tests/` in an uncommitted `tests/autoload.php`
  edit and ran `make phpstan ARGS=--autoload-file=<scratch prepend>`; tests reflecting fixture classes
  (`PreAnalysisIndexBuilderTest`) still fail in any worktree (6 failures at the base commit too) because PHPStan's
  reflection locates fixtures through the main checkout's autoload paths. CI is authoritative.

## rulings to record

- Loaded PHP extensions in store salts (2026-11-28): an extension changes a stored answer only through a reflection.
  PHPStan reflects an internal symbol from phpstorm-stubs where they have it (in the version `ExtensionVersionProvider`
  selects) and from the running PHP otherwise. So the salt holds the running PHP version, the stub extension versions
  (`ExtensionVersionProvider::getCacheKey()`) and the internal symbols the running PHP defines, the stubs lack and the
  configured paths' files mention (by token, case-insensitively, a namespaced one by its last segment); never the
  list of loaded extensions. On this machine the stubs lack `pcntl_setns`, `Dom\DOMException`, four `AI_IDN*`
  constants and Core's `TRUE`/`FALSE`/`NULL`; with spx loaded also its three functions. Vendor files are not scanned
  for mentions: a vendor body naming an unstubbed extension symbol is accepted as a gap.
- Token facts are kept per file path under the content hash they were read from, never under (size, mtime): a content
  change keeping both is seen (`TokenFactsStoreTest::testAContentChangeKeepingSizeAndMtimeIsSeen`). One file per PHP
  version (token ids differ between versions), written atomically by any process that tokenised something, merged
  over what is on disk, without the paths that no longer exist. A lost update between two workers only costs a later
  tokenisation.

## internals docs

- `docs/internals/latte.md` ("Kept per body", the `PhpstanConfigSalt` parenthesis) and
  `docs/internals/supported-versions.md` (the line saying `PhpstanConfigSalt` mirrors
  `EXTENSIONS_NOT_INVALIDATING_CACHE`): replace "the PHP extensions" with "the extension versions selecting PHPStan's
  stubs and the internal symbols missing from them that the configured paths mention"; the PHPStan internals now
  read are `ExtensionVersionProvider::getCacheKey()` and the scoped `PhpStormStubsMap` (found through the `use`
  statement of `ExtensionVersionProvider`'s file; if not found, every internal symbol counts).
- `docs/internals/phpstan-engine.md`, result cache: a value extension's `getValue()` that needs a file's tokens reads
  them from `TokenFactsStore` (content-hash keyed, persisted), never tokenises an unchanged file again; `FileHashes`
  is the per-process hash memo they share.
- `docs/internals/latte.md` ("Classes are told from interfaces and traits by their declaration"): the scan is
  `Support\ClassLikeDeclarations` over the tokens `TokenFactsStore` keeps; `FileClassScanner` only asks it.

## measurements

Generated app `120 200 60 120 2000` (2,960 PHP files), 8 processes, PHP 8.4 with PHPStan's restart settings, warm run
without `--debug`, identical output in every run (md5 of the raw error list). Machine load was high (1-minute load 26–39
on 32 cores, other agents' suites), so absolute times are noisy; the counters are exact.

- Coordinator attribution before (1 ms sampling, 2,866 samples): library 1,630 samples; `SourceTokenDigest::of` 445
  (Forms 400, component tree 45), the pre-analysis build 576 (`FileClassScanner` 227, envelope reads 207, forms
  registration reader 69), PHPStan's `LatteRoutingParser` parses 196.
- After: library ≈1,220 of ≈2,800; no `SourceTokenDigest`/token_get_all frame; `FileClassScanner` 36.
- Warm, interleaved B/W ×4 at load ≈28: base wall 5.6/6.1/7.0/7.1 s, user 4.9/5.4/5.8/5.8 s; branch wall
  4.7/7.3/4.6/4.7 s, user 4.1/4.8/3.9/4.1 s; peak RSS 836 MB → 840 MB (the store, 2.2 MB on disk, 7 ms to unserialise).
  At load ≈18 earlier: base user 4.2/4.2, branch 3.4/3.7.
- Steady state: the store file is not rewritten by a warm run (no process tokenised anything).
- A run with spx loaded (PHPStan discards its own result cache either way): base 51.3 s wall / 234 s CPU (stores
  discarded, a first run), branch 27.2 s / 171 s (stores kept, a cold run); switching back: base 63.8 s / 304 s,
  branch 28.0 s / 177 s.
