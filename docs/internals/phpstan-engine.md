Maintainer documentation; the user-facing guide is ../README.md.

# PHPStan engine behaviour

PHPStan 2.x behaviour the code relies on and that its documentation does not make obvious. Where the library works
around a behaviour, the entry is in [phpstan-workarounds.md](phpstan-workarounds.md) instead; test-harness traps are in
[testing.md](testing.md#phpstan-test-harnesses).

## Parsing a file other than the scope's

- `defaultAnalysisParser` (`PathRoutingParser`) returns a body-less AST for a file outside the analysed paths. Read
  full bodies with the `phpstan.parser.richParserNodeVisitor` attributes through the shared rich parse
  (`orisai.trace.sharedRichParser`, [tracing](tracing.md#parses)), never `currentPhpVersionRichParser` itself,
  which parses again on every call; `currentPhpVersionSimpleParser` strips bodies. The Latte pipeline uses `currentPhpVersionSimpleDirectParser`
  (uncached, names resolved, bodies kept).
- `CachedParser` returns shared nodes for byte-identical source, from `parseFile()` of two files as from
  `parseString()`. Never mutate a cached AST in place.
- Never hand a `phar://…phpstan.phar/…` stub path to a parser pinned to a PHP version or to `FileSystem::read()`:
  modern stub syntax yields "Result is incomplete because of severe errors", and `realpath()` is false for `phar://`.
  Every read or parse site guards with `strncmp($f, 'phar://', 7) !== 0 && is_file($f)`.
- No rich parse, `$scope->getType()` or reflection re-entered from inside an analyzer walk: it destabilises the parser
  (the single-file `.latte` segfault was this class, fixed by the visited set of `LatteRoutingParser`). Interprocedural
  parsing happens at the extension layer, between resolution steps.
- A cache key identifies the AST's own file, never the scope's file; otherwise one method's result poisons another's.
- `$scope->getType($node)` on a node of a foreign AST is garbage, because its variables are not in that scope. Derive
  such types scope-free (declared types through reflection, `LocalVariableClassTracker`), and never cache a result
  computed under a foreign scope under a scope-independent key.
- An "is this file analysed?" check answers differently for `analyse <file>` and for a whole-project run. Judge a
  change on the whole project.

## Result cache

- `ResultCacheManager::restore()` compares file content hashes before it looks at exported nodes. Data produced during
  analysis reaches a warm run only as real file content inside the analysed paths or as a tracked value; that is why
  the narrowing store is slice files.
- Invalidation is single-hop per run: the dependent set is computed when the run starts, so a change of exported nodes
  during the run does not cascade. Transitive dependencies need direct edges.
- Changing extension source inside the analysed project, or changing `ignoreErrors`, does not invalidate the result
  cache (errors are cached unfiltered). Clear it before every before/after comparison.
- Since 2.3.6 (`2087ab9c5`) an analysed file written to after `restore()` took its `stat()` (size, mtime, ctime,
  inode) is saved as "changed during the analysis": the next run re-analyses it and the files depending on it. The
  `stat()` is the first thing `restore()` does, before the meta extensions run, so every file the pre-analysis build
  rewrites in `%paths%` costs one more run; 2.3.5 hashed a cold run's files after the build and did not notice. Keep
  generated files the coordinator rewrites outside `%paths%` (the discovery store's default is under `%tmpDir%`).
- Since 2.3.6 (`603c305a6`) the files of the project's Composer autoload entries are tracked like scanned files, in
  every analysis run from the project root: `tests/` of this repository too. A file vanishing between being listed
  and being hashed aborts the run with `CouldNotReadFileException`.
- Since 2.3.6 (`2decb5fe8`) a file appearing re-analyses only the files whose class, function or constant lookups it may
  answer; 2.3.5 also re-analysed every file with an error. An exact re-analysed set in a test differs between them.
- With `reuseCollectedDataRuleErrors` (2.3.6+, on in `bleedingEdge.neon`) a rule on `CollectedDataNode` that reads
  collected data (`get()`, `iterate()`) is stored with the hashes of the collectors it read and every value dependency
  recorded while it ran (`ValueDependencyCollector::getCollectedDataRuleValues()`, computed right after it ran, cold
  runs included); before running it again, `AnalyserResultFinalizer::canReuse()` compares the hashes and then computes
  each recorded value in its recorded order, stopping at the first that differs. Besides `trackValueDependency()`,
  every class, function and constant the reflection provider is asked about, found or not, is recorded
  (`MemoizingReflectionProvider` → `recordFoundSymbol()`), `ObjectType` operations included, and every value
  `DeclarationDependencyTracker` recorded for any class of the process is added to every such rule. A found class's
  value is the exported nodes of it and its ancestors (`ClassResultCacheValueExtension`): reflecting, locating and
  parsing their files. What a rule on collected data may track: nothing where it reads only collected data (the hashes
  decide); `RerunValueExtension` first where it reads anything else (stores, files, reflection), so `canReuse()` stops
  at it before reaching the lookups. A rule that never reads collected data always runs and records nothing.
- A `ResultCacheValueExtension::getValue()` runs in the coordinator's `restore()` on every warm run, before anything
  is reflected there: each class it reflects is located and parsed then. A value over a set of classes reflects only
  the candidates the stored facts already narrow to (`SubclassUniverse` reflecting every first-party class cost a warm
  run 0.5 s and 170 MB on 3,000 classes). A `getValue()` that needs a file's tokens reads them from
  `Tracing\Support\TokenFactsStore` (`%tmpDir%/orisai-trace/token-facts`, per path under the content hash they were read from,
  one file per PHP version and digest of `src/Support/`, written atomically by any process that tokenised something,
  merged over what is on disk, the files of another digest of the same PHP version deleted),
  never tokenises an unchanged file again; `Tracing\Support\FileHashes` is the per-process hash memo they share.
- The pre-analysis build forks inside `ResultCacheManager::restore()` (the meta extension), before PHPStan starts its
  own workers; no event loop or server socket exists yet. A forked child ends with SIGKILL to itself after writing its
  result, so the coordinator's shutdown functions and destructors never run twice.
- What a process records as value dependencies of an entry (`ValueDependencyCollector`) depends on what the process
  looked up before: PHPStan answers a repeated lookup from its own caches and records nothing. An entry computed in a
  fresh worker therefore records a superset of what the same entry records when computed after other units in one
  process (seen: `ClassResultCacheValueExtension` `Nette\Application\UI\never` `missing`). Stub file paths and the
  stat in PHPStan's own source-locator cache entries vary the same way. The serial build had this order dependence
  already (a first run against a cold run).
- `Composer\InstalledVersions` can answer with the phar's bundled packages once a container boots in-process. Versions
  are read from the project's own install data (`ProjectInstalledVersions`).

## Rules and extensions

- Since 2.3.6 a collector's `processNode()` scope is `Scope&CollectedDataEmitter&DependencyTracker`, and
  `DependencyTracker` and `CollectedDataEmitter` are `@api-do-not-implement`. A test double is built from
  `TrackingScope`, which extends all of them.
- Since 2.3.6 (`7c155a9dc`) `Foo::class` goes through the restricted class constant usage extensions, so
  phpstan-deprecation-rules reports it on a deprecated class (`classConstant.deprecatedClass`).
- Since 2.3.6 the receiver of a nested `isset()`/`??` link is read from the scope state, skipping expression type
  resolvers ([workaround](phpstan-workarounds.md#nested-isset-and--links-skip-expression-type-resolvers-236)).
- A `fixNode()` fix is rendered eagerly when the error is created, with the format-preserving printer over the real
  token stream ([fixes on template files](phpstan-workarounds.md#fixes-on-template-files)).
- Core marks `continue.outOfLoop`, `break.outOfLoop`, `parameter.this` and `parameter.duplicate` as non-ignorable, so
  they cannot be baselined. A required parameter injected into `main()` or `prepare()` would be a non-ignorable
  `parameter.notOptional`, hence the `latteMain`/`lattePrepare` methods.
- Compiled templates have no namespace, so a rule matching a helper function matches the fully qualified and the
  short name. Vendor-generated shell code leaking findings is reduced to a typed `Helpers` call, never ignored as a
  family.
- `conditionalTags` only adds tags and never removes a hard-coded one, which is why phpstan-nette needs the patch
  making its extensions switchable.
- Dynamic return types are the union of every applicable extension's result, plus the native return type only when
  some object class of the receiver is handled by no extension. phpstan-nette answers an unresolved offset with
  `IComponent` on a forms container and with `mixed` on `UI\Control`.
- The `offsetGet()` call PHPStan synthesises for `$x['k']` has no source position, and its `var` may be a `TypeExpr`;
  nothing may rely on node positions there.
- A type that must short-circuit instead of joining phpstan-nette's union is an `ExpressionTypeResolverExtension`
  ([several return type extensions are unioned](phpstan-workarounds.md#several-return-type-extensions-are-unioned)).
- Registering a `TypeSpecifyingExtension` makes the method a check method for the impossible-check rule; checking a
  receiver that is already narrowed then reports `alreadyNarrowedType`.
- An `ObjectType` subclass used as a marker (`ContainerMissingServicesType`) needs its own `describe()`, because the
  static `isSuperTypeOf` cache of `ObjectType` is keyed by the description (`VerbosityLevel::cache()`). The Forms
  carriers describe there with their class (`parent::describe()`, which adds the declaration line and the type's
  class) and a digest of their shape and validation (`FormShapeType`, `FormReplicatorType` also with its row and own
  children); the other levels keep what users read (`FormReplicatorTypeTest`).
- shipmonk's `ReflectionBasedMemberUsageProvider::getUsages()` is public, so a subclass names its helpers differently.
- A docblock tag regex is anchored to the start of a docblock line; otherwise the extension's own prose docblocks
  match it (the `@form-*` tags hit this twice).
- `Type::isDecimalIntegerString()` (PHPStan 2.2.2+) is used yes-only (`ShapePath::isRowKeyType()`). Offset existence
  is never answered `No`: core would report it a second time beside `FormShapeUnknownAccessRule`.

## Type traversals and recursive types

Every method of `src/` walking a type into itself or its values, checked on 2026-12-06 for a recursive type (PHPStan
2.4 `RecursiveType`, `__recursive<…>`/`__recursion<N>`, recursive aliases), whose value methods unfold to the body:

- `ComponentTypes::contains()` (what a collection may hold): a seen-set by cache description and 16 levels, answering
  "may" past the cap — terminates, `ComponentTypesTest::testARecursiveTypeEnds` (leaves with a component and data only).
- `VarTypeExpressionChecker::isValidSuperType()`: `MAX_DEPTH` and an equality stop — terminates.
- `ClassProfiles::atoms()`: recurses only through late-resolvable types and template bounds, never into values —
  terminates.
- `TypeCanonicalizer::canonicalize()`: recurses on union, intersection and `ArrayType` members only; a `RecursiveType`
  is a `CompoundType` without `getTypes()`, returned as is — terminates (structure is finite).
- `FormWriteAccessRule::checkShape()`: recurses on the form shape's containers (finite), the type only read a level per
  container — terminates.
- `ComponentAdds::handedTo()`: one level (an untyped receiver's method's own callees) — terminates;
  `ComponentAdds::typeOfOrigin()` (`dim`, `iter`, `dims`): bounded by the origin's length and a depth, `dims` joined
  at most 8 times until it stops growing (a recursive type's element is itself, so it converges at once) — terminates.
- `AssignedValueTyper::resolve()` (value, key, offset, element sources): a depth and a read set — terminates.
- `TypeTraverser::map()` users (`ScopeValueTyper`, `FieldValues`, `VarTypeExpressionChecker`): PHPStan's traversal
  stays on a recursive type's body — terminates by PHPStan's design.
- Single-level reads (`ComponentRemovalCollector::receiver()`, `ComponentArgumentCollector::elementComponents()`,
  `ChoicePartKeyRule`, `ChoiceItemKeyResolver`, `Lifecycle`, `FormValuesObjectShapeType`) do not recurse.
- `LatteEdgeScopeCollector::describeCapped()`: describes and reads back once (a recursive type's description is
  `__recursive<…>`, pinned by `LatteEdgeScopeCollectorTest`).
