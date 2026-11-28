Maintainer documentation; the user-facing guide is ../README.md.

# Query tracing (study)

A read-only study of 2026-11-28 of the owner's idea: "SQL builders. Something like staabm/phpstan-dba with our tracing
and cache invalidation mechanics … we already walk the legacy files and components that build the queries, so we might
as well collect data for these queries at the same time". The owner confirmed the framing "our tracing feeding a query
resolver, not replacing one" as "exactly what I had in mind". Nothing is implemented.

**What was counted and how.**
- The consumer is the reference application at `/home/mabar/www/apps/fr/spring-slot3` (HEAD `d8b7beb44`), read only.
  Its PHPStan analysis was not run.
- I counted with a syntax-only script of my own (`sites.php`, [appendix](#appendix-scripts)), built on php-parser
  5.9. It covers `app/` (1,912 files), `content/` (117), `libs/` (52), `template/` (7) and the root scripts.
- It types receivers from declarations alone: property and parameter types, `@var` tags, assignments in the same body,
  `Environment::getDb()`, and the variables the bootstrap `template/init.php` defines. This is not PHPStan's scope.
- Coverage check (`coverage.php`): of every source line calling `->query(`, `->select(`, `->findBy(` or `->getBy(`,
  47 lines are not counted as sites. 44 of them are calls on a fluent that already exists, so they are no new site.

Everything measured is marked by its script. Inferred means my reading. staabm/phpstan-dba is not installed: what I
say of it comes from its README (fetched from GitHub, nothing about the consumer was sent) and from memory, marked as
such.

## Summary

**Findings**

1. **The consumer has 2,353 query-building sites, plus 1,264 calls of a LeanMapper repository's helper API**
   (measured).

   | Family | Sites |
   |---|---:|
   | Dibi string calls (`query`, `fetch*` on the connection) | 1,036 |
   | Dibi fluent builders | 1,014 |
   | Nextras DBAL `query`/`queryArgs` | 105 |
   | Nextras ORM `findBy`/`getBy`/… | 196 |
   | raw `mysqli` | 2 |
   | no PDO, no `mysql_*` | 0 |

   Of the LeanMapper helper calls, about 450 build queries from condition arrays (`fluentBy`, `fluentAll`, `fetchBy`,
   `fetchEntitiesBy`). The rest are persistence calls and `getById`.
2. **SQL text is almost always a literal at the call site.**
   - Of 1,852 SQL-string arguments, 1,767 (95.4 %) are literal. The rest:
     - 25 are assembled in the same body, 11 of them under branches;
     - 40 come from another body (a parameter, a property, a call, the script scope);
     - 20 concatenate runtime values, 4 of them from superglobals.
   - Of 3,974 fragment arguments of fluent builders (`where`, `select`, `orderBy`, …), 3,783 (95.2 %) are literal,
     106 come from another body and 67 concatenate runtime values.
   - The modifiers carry the dynamic parts instead: `%i` at 913 sites, `%n` at 557, `%s` at 239, `%table` at 31,
     `%sql` at 22.
3. **Builders are mostly local.** Of 1,015 builders (measured):
   - 733 (72 %) are created and finished in one expression;
   - 149 (15 %) are kept in a local and changed under branches or loops (up to 6 or more conditional calls on one
     builder);
   - 51 (5 %) are handed to another body, typically `ConditionFacade::set*Condition($fluent, …)` (about 50 calls) or a
     subquery `->where('… %sql', $sub)`;
   - 59 (6 %) are returned or stored.

   So 110 builders (11 %) cross a body boundary.
4. **The overlap with today's walks is partial** (measured, excluding the LeanMapper helpers):
   - 241 sites (10 %) sit in renderer classes (presenters, controls), which the Latte, tree and forms traces walk;
   - 1,139 sites (48 %) sit at a script's top level. phpstan-spaghetti walks those with PHPStan's own inference; the
     trace walks scripts only where forms ask;
   - 37 sites (2 %) sit in functions of script files;
   - **936 sites (40 %) sit in facades, CQRS queries and commands, repositories, mappers and console commands, which no
     domain walks.** The trace enters another object's method only when a traced value is handed to it
     ([tracing.md](tracing.md#calls)).

   These hold 86 of the 110 builders that cross a body boundary. "We already walk them" holds for the legacy scripts
   (but on phpstan-spaghetti's PHPStan walk, not the trace) and for the 10 % in renderers. A query domain needs its own
   entry points, every body creating a builder (896 bodies in 303 files), and a caller index for the returned builders.
5. **The schema is mostly a declared input, with one large exception.**
   - `migrations/structures/` holds 77 files. The squashed init has 9,244 lines and 420 `CREATE TABLE`.
   - Entity annotations (measured with `entities.php`): 63 Nextras ORM entities with 510 `@property` tags, and 247
     LeanMapper entities with 2,047.
   - **The exception:** per-project tables `_<project id>` are created at runtime
     (`app/Model/Forms/OldProjectFormRepository.php:782`, `ENGINE = MYISAM`) and get one column per question by
     `ALTER TABLE %n ADD %n %sql` (`:375`, `:422`). The source names them in 145 expressions in 50 files. Their columns
     are data, not schema.

**Recommendations**

1. **Most of the value needs no trace.** A resolver at one program point covers about 90 % of the sites: PHPStan's
   type of the SQL string, plus a stateful builder type carried in PHPStan's own scope (as `FormShapeType` is for
   forms), joined at branches by PHPStan. The trace adds the 11 % of builders and the 2–3 % of strings that cross
   bodies. That is "the trace feeding a resolver" with a narrow but real role.
2. **The smallest experiment.** It reports a dump, not findings ([experiment](#e-recommendation)):
   - the domain: Dibi fluent builders handed to another body (51) or returned (59);
   - the core walk: entry points at the bodies creating them, and `handsOver()` for the builder object;
   - the output per fetch site: the set of fragment templates.

   It is killed if fewer than half of the 110 builders end with a closed template set. Example of a builder that does
   not close: `ConditionFacade` builds its conditions from database rows, so column names come from data.
3. **Decide before the core's extraction** ([trace-extraction.md](trace-extraction.md#6-open-questions-for-the-owner)):
   - whether the core carries non-object abstract values (string templates);
   - whether it offers entry points of its own ("every body that creates a domain object") and a caller index;
   - whether a "named external input" mechanism (the DI container today, a schema tomorrow) is core.

   All three shape the core's contracts. A query domain over builder objects alone needs none of the string machinery.

## (a) What query-building code looks like, in numbers

### Sites by family and area (measured, `sites.php`)

| Family | `app/` | `content/` | `libs/` | `template/` | Total |
|---|---:|---:|---:|---:|---:|
| Dibi string call on a connection (`query`, `fetch`, `fetchAll`, `fetchSingle`, `fetchPairs`, `nativeQuery`, `dataSource`, `test`, `translate`) | 162 (12 through LeanMapper's connection, 8 by receiver name only) | 867 | 0 | 7 | 1,036 |
| Dibi fluent start (`select`, `update`, `insert`, `delete`, `command` on a connection) | 711 (127 in LeanMapper repositories) | 293 | 7 | 3 | 1,014 |
| Nextras DBAL `query`/`queryArgs` (104), mapper `builder()` (1) | 105 | 0 | 0 | 0 | 105 |
| Nextras ORM `findBy`, `getBy`, `getByChecked`, `findAll`, `findById(s)`, `getById(Checked)` on a repository or collection | 192 | 3 | 1 | 0 | 196 |
| raw `mysqli` | 2 | 0 | 0 | 0 | 2 |
| LeanMapper repository helper API (`App\Model\BaseRepository`: `fluentBy` 97, `fluentAll` 112, `fluentById` 7, `fetchBy` 140, `fetchEntitiesBy` 83, `fetchAll` 15, and persistence or id lookups: `getById` 341, `persistAndFlush` 297, `removeAndFlush` 49, `update` 50, `fetchEntities` 46, `insert` 25, `getByIdChecked` 2) | 1,120 | 124 | 20 | 0 | 1,264 |

The consumer's own wiring explains the mix:
- scripts get `$connection = Environment::getDb()` from the bootstrap (`template/init.php:48`), a `Dibi\Connection`;
- `app/Model` holds 259 LeanMapper repositories over `App\Model\BaseRepository` (`app/Model/BaseRepository.php:35`).
  Its helpers build Dibi fluents from condition arrays, for example
  `fluentAll() { return $this->connection->select($columns)->from($this->getTable(), $this->getAlias()); }` (`:172-174`);
- `app/Core` holds 62 Nextras ORM repositories and 62 mappers over `App\Base\Orm\BaseMapper`.

### How the SQL text is built (Dibi and DBAL string arguments; measured)

The classes are those of the brief. A site counts in the first class that applies, from 5 down to 1.

| Class | Dibi string | Dibi fluent start | DBAL | Total | `app/` | `content/` |
|---|---:|---:|---:|---:|---:|---:|
| 1 literal at the call site (a literal, a constant, a concatenation of literals, a same-class method returning only literals) | 1,000 | 681 | 86 | **1,767** | 729 | 1,021 |
| 2a assembled in the same body by concatenation | 11 | 0 | 3 | 14 | 6 | 8 |
| 2b assembled in the same body under branches (number of conditional pieces: 1–2) | 3 | 4 | 4 | 11 | 8 | 3 |
| 3 assembled across bodies (a parameter, a property, a call, a script-scope variable, unpacked arguments) | 13 | 19 | 8 | 40 | 24 | 16 |
| 4 built in a loop (as the primary class) | 0 | 0 | 0 | 0 | 0 | 0 |
| 5 runtime values concatenated into the text (4 of them `$_GET`/`$_POST`) | 9 | 8 | 3 | 20 | 6 | 14 |

These are the runtime pieces found in the non-literal texts (sites having each; one site can have several):
- 20 script-scope variables (assigned by an include, so they are invisible here);
- 14 properties, 9 parameters and 9 variables;
- 7 array elements;
- 5 `implode()` calls and 5 other calls;
- 4 superglobals;
- 2 closure `use` variables.

Fragment arguments of builder calls (`select`, `from`, `where`, `and`, `or`, `join`, `innerJoin`, `leftJoin`, `on`,
`orderBy`, `groupBy`, `having`, `set`, `limit`, …, 3,974 in total, measured):

| | Literal (34 of them with `%and`/`%or`/`%sql`/`%ex`) | Same-body concatenation or conditional | Across bodies | Loop | Runtime text | Array as conditions |
|---|---:|---:|---:|---:|---:|---:|
| `app/` | 2,397 | 2 | 97 | 0 | 55 | 5 |
| `content/` | 1,337 | 7 | 9 | 2 | 11 | 1 |
| `libs/` | 40 | 1 | 0 | 0 | 1 | 0 |
| `template/` | 9 | 0 | 0 | 0 | 0 | 0 |

These are the modifiers in literal SQL strings (sites using each, measured):

| Modifier | Sites |
|---|---:|
| `%i` | 913 |
| `%n` | 557 |
| `%s` | 239 |
| `%table` | 31 |
| `%sql` | 22 |
| `%f` | 16 |
| `%d` | 7 |
| `%m` | 6 |
| `%and` | 3 |
| `%column` | 3 |
| `%ex` | 2 |
| `%u` | 2 |

String calls with array arguments: 24 (19 in `content/`).

### What happens to a builder (1,015 builders, measured)

| Fate | Total | In renderers | In scripts | In script functions | In unwalked classes |
|---|---:|---:|---:|---:|---:|
| created and finished in one expression | 733 | 98 | 201 | 1 | 433 |
| kept in a local, not changed, fetched or iterated later | 11 | 0 | 3 | 0 | 8 |
| kept in a local, changed later unconditionally | 12 | 3 | 3 | 0 | 6 |
| kept in a local, changed under branches or in loops | 149 | 23 | 71 | 8 | 47 |
| handed to another body | 51 | 6 | 8 | 3 | 34 |
| returned or stored in a property | 59 | 6 | 0 | 1 | 52 |

For a builder kept in a local, these are the conditional calls on it:

| Conditional calls | Builders |
|---|---:|
| 0 | 60 |
| 1 | 69 |
| 2 | 52 |
| 3 | 20 |
| 4 | 9 |
| 5 | 3 |
| 6 or more | 11 |

What a chain ending in a fetch does with its result:
- assigned at 344 sites;
- returned at 82;
- used in place at 302.

A builder handed to another body goes to (`handed.php`):
- `->where()`, `->select()` and `->leftJoin()`, as a subquery (32);
- `ConditionFacade::setStatusCondition()` (12), `setNotDeletedCondition()` (12), `setNotExcludedFormCondition()` (11),
  `setClientsCondition()` (5);
- a dozen one-off helpers.

### Conditions as arrays (measured)

| | Literal array at the call site | Same body, assembled | Same body, conditional | Across bodies | Loop | Computed key |
|---|---:|---:|---:|---:|---:|---:|
| Nextras ORM `findBy`/`getBy`/`getByChecked` (99) | 91 | 1 | 3 | 3 | 1 | 0 |
| LeanMapper `fluentBy`/`fetchBy`/`fetchEntitiesBy` (320) | 301 | 3 | 4 | 9 (7 parameters) | 2 | 1 |

Of the literal arrays (393, ORM and LeanMapper):
- 16 keys use `->` relationship hops;
- 13 use an operator suffix (`>=`, `!=`, `~`).

### Representative snippets

These are short excerpts with their places, each reduced to the shape that matters. Long lines are cut (`…`).

- **Literal at the call site** (class 1, most of `content/`), `content/access_client.php:296`:
  ```php
  $info = $connection->fetch("SELECT project.name FROM %n JOIN %n ON … WHERE fk_user = %i AND …", …);
  ```
  And in the ORM, `app/Admin/Control/International/LinkAccessDatagrid/LinkAccessDatagrid.php:350`:
  ```php
  $this->internationalProjectLinkRepository->findBy(['id' => $ids, 'criterion->group->id' => $this->internationalProjectGroup->id])->fetchAll();
  ```
- **Same body, conditional** (class 2b), `app/ApiModule/v7AuditModule/classes/Service/ReportingService.php:140-155`:
  ```php
  $select = 'IF(SUM(points) > …) points, …';
  if ($forceUseBonusQuestions === true) { $select = 'SUM(points) points, …'; }
  $fluent = $this->connection->select($select)->from(…)->where('rfd.project_id = %i', …);
  if (count($questionNames) > 0) { $fluent->where('rfd.question_name IN (?)', $questionNames); }
  $reportingData = $fluent->fetch();
  ```
  And `app/Core/Benchmark/Query/GetBenchmarkAvailableYearsQuery.php:70-90`, where the SQL fragment and its argument
  list grow together under one `if` and are unpacked into `query()`:
  ```php
  $visitDateExpression = "NULLIF(%column, ''), " . $visitDateExpression;
  $visitDateArguments = [$specialMeaningColumn, ...$visitDateArguments];
  ```
- **Across bodies, built in a loop, runtime identifiers.** `content/export_commentary.php:152-158` builds a fluent and
  hands it to a facade:
  ```php
  $dibiFluent = $connection->select('form_note.id, …')->from(TableEnum::FORM_NOTE)
      ->innerJoin('%n f', '_' . $project_id)->on('f.id = form_note.fk_form')
      ->where('form_note.fk_project = %i', $project_id);
  $conditionFacade->setClientsCondition($dibiFluent, $user->id, $project_id);
  ```
  The facade then adds `->where('(%and)'|'(%or)', $or)` (`app/Facade/ConditionFacade.php:74-87`). `$or` is built in a
  loop from `getClientConditionFilters()`, whose items are `['%n %sql %s', $questionName, $conditionType, $value]` with
  the column name and the operator **read from database rows** (`:42-72`, the rows of `getClientConditions()`,
  `:136`).
- **Runtime text** (class 5), `content/form_list.php:1303-1351`. A `$sql` string is concatenated over 40 lines: the
  per-project table name, `sprintf(' AND _%u.id IN (%s)', …, implode(…))` and `$firewall->getId()`. It is then run by
  `$connection->fetchAll($sql)`. The DBAL equivalent is `app/Core/Scheduler/Query/JobRunStatsQuery.php:54`:
  ```php
  $this->connection->query(implode(' UNION ALL ', $selects), ...$args);
  ```
  Here the selects and their arguments are pushed in a loop.

## (b) What the trace would need

**Builders are objects, so the existing constructs map one to one.** A fluent builder is a traced object that receives
a sequence of calls, as a form receives adds:

| Query building | Existing trace construct | Where it lives today |
|---|---|---|
| `$fluent->where(…)` under an `if` | an arm; the join makes the clause *maybe* with the reason `conditionally in X::m()` | `Composer` branches, [tracing.md](tracing.md#composing-paths) |
| a clause added in a loop | `Loop`: zero or more runs, re-run until nothing grows | same |
| `setClientsCondition($fluent, …)` | a call handing over a traced value is entered (`handsOver()`), `$fluent` bound to the parameter | as forms' helper adds (`HelperParam*` fixtures) |
| a builder returned from `fluentAll()` and finished by the caller | the call's value is the returned object, an allocation named by the `new` site and the calls entering it | `ValueId::allocation()`, `CONTEXT_DEPTH` 3 |
| a callback stored on a data grid (`setDataSource($fluent)`, vendor) | handed to a modelled or opaque call: the builder is open from there on | `opaqueCall()`, `escaped()` |
| Dibi's and Nextras' own builder methods | a tested model of the vendor methods, not traced (dibi's `Fluent` is a `__call`-heavy class) | `TraceHooks::models()`/`boundaryCall()`, or a `BodyModels` file per vendor class, [tracing.md](tracing.md#body-models) |
| a fetch where the builder is read | a program point where the domain answers (`PathObserver::reached()`) | forms' `BodyPositions` |

A domain state per builder id would be a record of clauses with a presence, the way `FieldRecord` is the forms
domain's record per control: certain or maybe per path, with the reason. Inferred: this is the cheapest part, and it
needs nothing new from the core.

**Strings are different values.** The core follows objects only: `TraceHooks::value()` is "never asked for a value that
cannot be an object (a scalar, an array, an operation's result)" (`src/Tracing/Compose/TraceHooks.php:62-64`). A SQL
string assembled by concatenation would need an abstract value per local. These are the options, from cheapest up:
- a bounded set of constant strings, PHPStan's own union of constant strings;
- a template: a sequence of literal fragments and typed holes (`%i` → int, `%n` → identifier, `%sql` → fragment,
  `%and` → condition list), plus an "unknown fragment" hole;
- the template with the argument list kept beside it, positionally. The consumer grows both together:
  `GetBenchmarkAvailableYearsQuery.php:76-77` and `JobRunStatsQuery.php:47` push arguments as the text grows.

**Where PHPStan already gives it at one program point.**
- A same-body concatenation of literals, conditional or not, is a union of constant strings in PHPStan's scope at the
  call. Inferred from PHPStan's behaviour: up to a bounded number of combinations, after which it generalises to
  `literal-string` or `non-empty-string`. A loop gives `literal-string` when every piece is literal.
- So classes 1, 2a and 2b (1,792 of 1,852 strings) need no trace. A resolver reads PHPStan's type of the argument at
  the call, which is what the consumer's rules already do (below).
- For builders, a stateful type in PHPStan's scope does the same within a body. A `Fluent` type carrying its clauses,
  narrowed by a method-call type-specifying extension or `@phpstan-self-out` on each builder method, is joined by
  PHPStan at branches and loops. That covers 905 of the 1,015 builders: one expression, kept in a local, changed under
  branches. Inferred: this is what `FormShapeType` is for forms in this library today.

**Where a trace adds value across bodies.**
- **The 110 builders that cross a body (51 handed, 59 returned or stored).** PHPStan applies no effect of a call on an
  object argument (`@param-out` is for by-reference parameters), and it infers no return types across methods: the
  caller of `fluentAll()` sees the declared `Fluent`.
- **The 40 strings from another body.** A `literal-string` parameter would already be checked by PHPStan at the
  callers, if it were declared. The trace's gain there is not having to declare it.
- **Builders and strings that cross an include.** phpstan-spaghetti forwards PHPStan types by their description, and a
  stateful type does not read back from its description
  ([phpstan-spaghetti forms-bridge.md](../../../phpstan-spaghetti/docs/internals/forms-bridge.md#what-is-reported-today)).
  Not measured for queries. Forms found 0 forms read across includes.

**What the domain hands to a resolver.** For each fetch site (`fetch`, `fetchAll`, `fetchPairs`, `fetchSingle`,
iteration, `execute`) it hands the set of possible queries. Each query is:
- the template: literal fragments and holes, each hole with its modifier and PHPStan's type of the argument;
- the clauses' presence: certain, or maybe with the reason;
- the path label of each maybe;
- the openness of the set: it may also be another query because the builder was handed to unread code, the budget was
  spent, a fragment is unknown, or an identifier comes from data.

A resolver answers per template. The domain joins the answers: the row type of a maybe clause set is the union of the
row types, and an unknown fragment makes the row open.

## (c) What consumes it

**phpstan-dba.** From its README: it is configured in a bootstrap file through `QueryReflection::setupReflector()` with
a `RuntimeConfiguration` (`debugMode()`, `stringifyTypes()`, `analyzeQueryPlans()`, `utilizeSqlAst()`).
- **Reflectors:** `MysqliQueryReflector`, `PdoMysqlQueryReflector`, `PdoPgSqlQueryReflector`.
- **Record and replay:** `ReplayAndRecordingQueryReflector` over a `ReflectionCache::create()` file, with
  `SchemaHasherMysql` hashing the live schema. `ReplayQueryReflector` replays without a database.
- **Supported APIs:** doctrine/dbal, mysqli, PDO, and an API for custom access layers. Dibi and Nextras are not named.
- **What it reports:** result-set type inference, SQL errors, placeholder and bound-value mismatches, and query-plan
  analysis. Write queries are opt-in since 0.2.55.

From memory, not verified:
- it reflects a query by sending it (or `EXPLAIN` or `LIMIT 0` variants) to a real database and reading the result
  metadata;
- for a non-constant query it simulates the parts PHPStan types (an `int` becomes a sample value);
- an `@phpstandba-inference-placeholder` tag lets a method returning a fragment stand in for a literal.

**A resolver fed by our traces needs:**
- the schema;
- a parser of each driver's template syntax: Dibi's modifiers, `%and` arrays, `%sql` nesting, Nextras' `%column` and
  expression arrays;
- a per-driver mapping of column types to PHP types: Dibi rows are `Dibi\Row` objects, Nextras rows `Nextras\Dbal\Result\Row`,
  entities by their annotations.

**The schema is an input that is neither a PHP file nor a configuration value.** In the consumer it lives in:
- `migrations/structures/`: 77 files. The squashed init `2026-03-18-020716-init.sql` has 9,244 lines, 420
  `CREATE TABLE` and 18 views. 449 lines across the files alter tables. Triggers appear on 97 lines of the init;
- `migrations/basic-data/` and `migrations/dummy-data/` (data);
- entity annotations, which are a second, partial schema: 63 Nextras ORM entities (510 `@property`) and 247 LeanMapper
  entities (2,047 `@property`). The consumer already loads the ORM's metadata for its own rules through a bootstrap
  file (`tests/PHPStan/Orm/orm-metadata-loader.php`);
- the per-project tables `_<project id>`, created at runtime with fixed columns plus one column per question
  (`OldProjectFormRepository.php:375,422,782`). Nothing static gives their question columns.

**How it would enter the stores' invalidation.** The library already handles one such input, the compiled DI
container ([dic.md](dic.md#cache-freshness)):
- every registry question a file asks is recorded through the scope's `DependencyTracker` as a value key, and
  `ContainerValueExtension` values that key by the current answer (`src/Dic/Cache/ContainerValueExtension.php`);
- a rebuild that answers every question alike re-analyses nothing, and a removed service re-flags exactly its readers.

A schema maps onto the same mechanism:
- a key per question (`schema:<table>` valued by a digest of its columns and types, or `schema:<table>.<column>`);
- a loader of the schema, configured like `orisai.nette.dic.containerLoader`. It could be a recorded snapshot (a JSON
  file, which then is a hashed file dependency) or a live database (phpstan-dba's replay cache and schema hash are that
  design).

Persisted traced answers (the template sets) would key the schema questions as contributor fingerprints, the
`\0fingerprint` keys of `Forms\Cache\DependencyRecorder`, not as files. A migration then re-analyses only the fetch
sites whose tables changed. Per [invalidation.md](invalidation.md#where-an-input-goes), this is "a per-file input" when
asked per site, and "an analysis-wide input" if the snapshot were hashed whole. The per-question form is the one that
keeps warm runs cheap.

**The answers.**
- **Row shapes at fetch sites.**
  - The consumer types `fetch()` as `Row|null` and `fetchAll()` as `array<Row>` today, with no columns
    (`tests/PHPStan/Dibi/DibiFluentReturnTypeExtension.php`, `DibiResultReturnTypeExtension.php`,
    `DibiConnectionReturnTypeExtension.php`).
  - A resolver would give `Row` with known properties and types. Inferred: PHPStan 2's `object{…}` shapes or a custom
    type.
  - The same for `fetchPairs()` key and value types, and for entity hydration
    (`createEntity(Row)` in `App\Model\BaseRepository::createEntity()`) checked against the entity's annotations.
- **Parameter checks.** A modifier against its argument's type: `%i` given a string, `%n` given a non-literal, an
  `%and` array's keys.
- **Identifier and injection rules.**

What a trace adds to each of the consumer's own rules (read in `tests/PHPStan/{Dibi,Dbal,Orm}`):

| Consumer rule | What it checks today (at one program point, PHPStan's type) | Baselined (`baseline.php`) | What a trace adds |
|---|---|---:|---|
| `Dibi\ConnectionLiteralStringRule`, `ConnectionLiteralStaticCallLiteralStringRule`, `LiteralConstructorLiteralStringRule` | the SQL argument of a connection method is `literal-string` | `app.sql.dibiLiteralString` 45 entries, 69 errors (`app/` 44, `content/` 25) | the 40 strings from another body: proving every caller passes a literal, without a `literal-string` declaration; the 20 runtime texts stay errors (rightly) |
| `Dibi\FluentLiteralStringRule` | fragment arguments of fluent methods are `literal-string` | `app.sql.fluentLiteralString` 77 entries, 119 errors (`app/` 108) | the 106 across-body fragments (`app/` 97): helper parameters and properties holding literals |
| `Dibi\SqlFragmentParserRule` | per modifier in a literal fragment: `%SQL` given a literal or `Dibi\Literal`, `%and`/`%or`/`%a`/`%v`/`%m`/`%by` arrays with literal keys, `%ex` element 0 literal | `app.sql.dibiRawSqlModifier` 28 entries, 51 errors; `dibiArrayKeyModifier` 1 entry, 7 errors | the fragment and its arguments travelling together across bodies (`GetBenchmarkAvailableYearsQuery`'s spread arguments, `ConditionFacade`'s `%and` lists built in a loop): checked where the query is finished, not where each piece is |
| `Dibi\QueryArrayCallRule`, `Dbal\QueryArgsArrayRule`, `Dbal\ConnectionLiteralStringRule` | the array-call form's element 0 is literal; DBAL's SQL is literal | `app.sql.nextrasLiteralString` 1 entry, 2 errors | as above |
| `Orm\RepositoryQueryRule` (1,401 lines) | `findBy`/`getBy` arrays against the ORM metadata: keys, `->` paths, operators, value types, enum values; `cannotValidate` when the array is not visible | `cannotValidate` 1, `idTypeMismatch` 1 (2 errors), `entityInsteadOfId` 1 (3 errors) | the 8 condition arrays assembled under branches, in loops or across bodies |
| `Dibi*ReturnTypeExtension` | `Row`, `array<Row>`, `int` for `execute(dibi::AFFECTED_ROWS)` | — | nothing by itself; the resolver gives the row shapes, the trace only the queries of the 110 cross-body builders |

## (d) The overlap argument, quantified

Sites by the body they sit in (measured with `overlap.php`, `bodies.php`; LeanMapper persistence helpers excluded):

| Body | Sites | Bodies | Files | Walked today by |
|---|---:|---:|---:|---|
| A: presenter or control methods, their closures (lifecycle and factory methods 76 sites, closures 24, other methods 141) | 241 | 267 | 109 | the Latte trace (every lifecycle path; `Lifecycle::external()` for methods no path entered, [tracing.md](tracing.md#the-nette-lifecycle)), the tree and forms traces (constructor, factories, handlers) |
| B: a script's top level, its closures | 1,139 | 111 | 104 | phpstan-spaghetti's PHPStan walks (every script, every include context); the trace's `invokeScript()` only where forms read a form-typed local |
| C: a function in a script file | 37 | 17 | 11 | none (PHPStan's own analysis only) |
| D: facades 279, other classes 287, LeanMapper repositories 139, CQRS 109, console commands 78, ORM repositories 37, mappers 7 | 936 | 896 | 303 | **none**: a call from a presenter to `$this->userFacade->getUsers($id)` hands no traced value, so no domain enters it ([tracing.md](tracing.md#calls)) |

The LeanMapper helper calls (1,264) split A 317, B 118, C 6, D 823.

What this means for "collect data on the same walk":

- **Renderers (A, 10 %).** These bodies are walked, and a query domain could ride the same walk. But the Latte walk
  runs every action path through the lifecycle, while a query site needs only its own body's paths. Riding along adds
  the path splits of Latte's variables for nothing (the profile measured that path variables cost 47 points of memo
  potential). Inferred: a merged walk helps here only once the core has the keyed domain states of
  [trace-extraction.md](trace-extraction.md#3-several-domains-on-one-walk).
- **Scripts (B, 48 %).** These are walked by PHPStan's inference in phpstan-spaghetti, which holds the real scope at
  every point. 1,021 of the 1,062 SQL strings in `content/` are literal at the call, and 201 of the 286 builders in scripts
  are one expression. So the scope at the call answers most of B without the trace. The trace's script walk would add the
  71 builders changed under branches, which a stateful type in PHPStan's scope also handles, and the 8 that cross a
  body. Collecting "on the same walk" here means a PHPStan collector or type extension during phpstan-spaghetti's or
  PHPStan's own analysis, not the trace.
- **Unwalked classes (D, 40 %).** They hold 86 of the 110 cross-body builders. A query domain needs entry points of its
  own:
  - every body that creates a builder (896 bodies), which `Lifecycle::external()` already does for renderers' methods
    nobody calls;
  - the bodies a builder is handed to, followed as the core already does;
  - for returned builders (52 in D, for example `fluentAll()` and `fluentBy()` returning a `Fluent`), the callers. This
    needs a caller index: the `wip/call-index` branch builds one, not read here.

  The owner's "we already walk them" holds for none of these.

**The overlap claim holds for about 10 % of the sites on the trace and for about half on PHPStan's own walk.** The cost
of a query domain would mostly be its own walks of about 900 model-layer bodies. Most of those are short: 733
builders are one expression.

## (e) Recommendation

### The smallest experiment that would prove or kill the idea

- **Scope:** one driver (Dibi) and one class of sites: the 110 builders that cross a body boundary (51 handed, 59
  returned or stored). These are the sites PHPStan alone cannot answer.
- **What it builds:**
  - a domain over the core whose state is a clause record per builder id;
  - models of `Dibi\Fluent`'s builder methods as `boundaryCall()`: each clause is recorded with its literal fragment or
    "unknown fragment", and PHPStan's type of each argument through `ExpressionTypes`;
  - entry points at the bodies creating the builders, and the callers of the methods returning them, found by a
    syntax pass for the experiment;
  - a test function `dumpQuery($fluent)`, like `dumpComponent()`, that prints the template set at its point.
- **What it reports:** no findings. A census over the consumer: per fetch site, whether the template set is closed,
  how many templates it has, how many holes are unknown fragments, and why each open set is open (handed to unread
  code, identifier from data, budget).
- **What it costs:** inferred, about 600–1,000 lines with fixtures (a domain, the models and a dump rule), on the
  current core without the multi-domain contracts. The cost is measured by the core's counters: traces, bodies
  entered, spent traces.
- **Kill criterion:** fewer than half of the 110 builders end with a closed template set. Example of what would kill
  it: `ConditionFacade::setClientsCondition()` adds `(%and)` over a list built from database rows, with the column
  name a `%n` of a value read from the database (`app/Facade/ConditionFacade.php:42`, `getClientConditionFilters()`). The
  template closes, but its identifiers are unknown, so a row type cannot be resolved. A template with unknown
  identifiers still allows parameter checks, so the criterion should count "closed" and "resolvable" separately.
- **Next, if it survives:**
  - the in-body stateful type for the other 905 builders, in PHPStan's scope, without the trace;
  - the schema as a value dependency (above);
  - a resolver for the literal templates. Only then does sharing the walk with other domains matter.

### What to decide before the core's extraction

1. **String-template values in the core.** The experiment needs none: builders are objects, and fragments are read at
   the call through PHPStan's types. The 40 across-body strings, and SQL returned by helpers, would need the core's
   locals to carry a domain's abstract values for non-objects. **Recommended:** lift the "never asked for a scalar" rule
   of `TraceHooks::value()` per domain (a domain declares that it traces scalars) only when the experiment's second
   stage needs it. Do not put a string lattice in the core now. But keep the keyed-state contract open to per-local
   domain values.
2. **Domain-labelled events.** A query domain riding a renderer's walk must tell its events and budget from the Latte
   domain's ([trace-extraction.md, section 3](trace-extraction.md#proposed-shape-contracts-only)).
3. **Entry points beyond component owners and scripts.** "Every body that creates a domain object" and "the callers of
   a body returning one" are neutral entry points. Today the first exists only inside `NetteTracing\Lifecycle`, and
   the second not at all.
4. **A named external input in the core.** The DI container is a value dependency today (`Dic\Cache`). A schema would
   be the second, so the plumbing (question keys, a loader, fingerprints in stored answers) belongs in the core or its
   support.

### Open questions for the owner

1. **Do the per-project `_<id>` tables count as schema?** Example: `content/export_commentary.php:154` joins
   `'%n f', '_' . $project_id`. Its fixed columns (`id`, `fk_user`, `fk_statut`, …,
   `OldProjectFormRepository.php:782`) are known. Its question columns are added at runtime. Options:
   - type the fixed columns and leave the rest open;
   - a schema option per table pattern;
   - ignore such joins.
2. **Is a live database acceptable as an analysis input, or only a recorded snapshot?** Example: phpstan-dba's replay
   cache with a schema hash, against a JSON snapshot generated from `migrations/structures/` by running them into a
   scratch database. Remember that CI must run cold, and warm must equal cold.
3. **Which row type should a fetch site get?** Example: `$info = $connection->fetch("SELECT project.name FROM …")`
   (`content/access_client.php:296`) could be `Dibi\Row` with a known `name: string`, `object{name: string}`, or an
   array shape. Dibi's `Row` is both an object and `ArrayAccess`, and the consumer reads `$info->name` and `$info["…"]`
   in the same file.
4. **Are runtime identifiers from data findings?** Example: `ConditionFacade` builds `%n` column names from database
   rows. `%n` escapes them, so there is no injection, but no static row type exists. Should this be silent (`%n` is the
   safe path), a "possibly" finding, or open the result only?
5. **Should across-body `literal-string` be proven by the trace, or declared?** Example: the 106 across-body fluent
   fragments (`app.sql.fluentLiteralString`, 119 baselined errors) would mostly disappear by declaring the helpers'
   parameters `literal-string`, which PHPStan then checks at every caller without a trace.
6. **Which entry points may a query domain use in a library project?** Example: a facade method `fluentAll()` called
   from nowhere in the project. Following the package-type ruling, it is a possible entry in a library and dead in a
   project ([design-rulings.md](design-rulings.md#tracing), "Whether an uncalled public method counts…").

## Appendix: scripts

Run from the scratch directory with `php8.4`. All arguments are paths: the consumer's root and the php-parser autoload
of the library's dependencies (`<phpstan-nette>/vendor/autoload.php`). They only read.

```sh
php8.4 -d memory_limit=4G sites.php <app> <autoload> --json sites.json > sites.txt   # census, ~6 s
php8.4 coverage.php <app> sites.json        # grep lines not counted as sites
php8.4 overlap.php sites.json               # walks × areas, builder fates
php8.4 bodies.php sites.json                # distinct bodies per walk (needs overlap-fns.php: the walked() function of overlap.php)
php8.4 handed.php <app> <autoload> sites.json   # callees of handed builders
php8.4 baseline.php <app>/tests/phpstan.baseline.php
php8.4 entities.php <app> <autoload>
grep -rlE "(\"_\" ?\. ?\\\$[a-zA-Z_]+|'_' ?\. ?\\\$[a-zA-Z_>-]+|sprintf\('_%[du]')" app content libs template --include=*.php | wc -l   # per-project tables (files)
```


`sites.php`:

```php
<?php declare(strict_types = 1);

// Read-only census of database query sites in a PHP application.
// Usage: php8.4 sites.php <app root> <php-parser autoload> [--json out.json]
// Parses app/, content/, libs/, template/ and the root *.php files, types receivers by a small syntax-only resolver
// (declared property and parameter types, assignments in the same body, a few known factories), and classifies
// every query site: driver, how its SQL or condition is built, and the kind of body it sits in.

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;

$root = rtrim($argv[1], '/');
require $argv[2];
$jsonOut = null;
for ($i = 3; $i < $argc; $i++) {
	if ($argv[$i] === '--json') { $jsonOut = $argv[++$i]; }
}

$files = [];
foreach (['app', 'content', 'libs', 'template'] as $dir) {
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
			$files[] = $f->getPathname();
		}
	}
}
foreach (glob("$root/*.php") as $f) { $files[] = $f; }
sort($files);

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$finder = new NodeFinder();
$asts = [];
$classes = []; // lower fqcn => ['name', 'parent', 'file', 'props' => [prop => [lower fqcn...]], 'interfaces']
foreach ($files as $file) {
	try {
		$ast = $parser->parse(file_get_contents($file));
	} catch (Throwable $e) {
		fwrite(STDERR, "parse error $file\n");
		continue;
	}
	$t = new NodeTraverser();
	$t->addVisitor(new NameResolver(null, ['replaceNodes' => true]));
	$t->addVisitor(new ParentConnectingVisitor());
	$ast = $t->traverse($ast);
	$asts[$file] = $ast;
	foreach ($finder->findInstanceOf($ast, Stmt\Class_::class) as $class) {
		if ($class->namespacedName === null) { continue; }
		$name = $class->namespacedName->toString();
		$uses = useMap($ast);
		$props = [];
		foreach ($class->getProperties() as $p) {
			$types = typeNames($p->type);
			if ($types === [] && $p->getDocComment() !== null && preg_match('~@var\s+([^\s]+)~', $p->getDocComment()->getText(), $m)) {
				$types = docTypes($m[1], $uses, $class->namespacedName);
			}
			foreach ($p->props as $pp) { $props[$pp->name->toString()] = $types; }
		}
		$ctor = $class->getMethod('__construct');
		if ($ctor !== null) {
			$paramTypes = [];
			foreach ($ctor->params as $param) {
				if ($param->var instanceof Expr\Variable && is_string($param->var->name)) {
					$paramTypes[$param->var->name] = typeNames($param->type);
					if ($param->flags !== 0) { $props[$param->var->name] = typeNames($param->type); }
				}
			}
			foreach ($finder->findInstanceOf($ctor->stmts ?? [], Expr\Assign::class) as $as) {
				if ($as->var instanceof Expr\PropertyFetch && $as->var->var instanceof Expr\Variable && $as->var->var->name === 'this'
					&& $as->var->name instanceof Node\Identifier && $as->expr instanceof Expr\Variable && is_string($as->expr->name)
					&& ($props[$as->var->name->toString()] ?? []) === [] && isset($paramTypes[$as->expr->name])) {
					$props[$as->var->name->toString()] = $paramTypes[$as->expr->name];
				}
			}
		}
		foreach ($class->getMethods() as $method) {
			if (strncmp($method->name->toString(), 'inject', 6) === 0) {
				foreach ($method->params as $param) {
					foreach ($finder->findInstanceOf($method->stmts ?? [], Expr\Assign::class) as $as) {
						if ($as->var instanceof Expr\PropertyFetch && $as->var->name instanceof Node\Identifier && $as->expr instanceof Expr\Variable
							&& $param->var instanceof Expr\Variable && $as->expr->name === $param->var->name) {
							$props[$as->var->name->toString()] = typeNames($param->type);
						}
					}
				}
			}
		}
		$classes[strtolower($name)] = [
			'name' => $name,
			'parent' => $class->extends ? strtolower($class->extends->toString()) : null,
			'file' => $file,
			'props' => $props,
			'methods' => array_map(fn ($m) => strtolower($m->name->toString()), $class->getMethods()),
		];
	}
}

// Vendor parents that matter for the kinds of classes and receivers.
$vendorParents = [
	'leanmapper\connection' => 'dibi\connection',
	'leanmapper\fluent' => 'dibi\fluent',
	'app\base\orm\baserepository' => null,
];

function ancestors(string $lower): array
{
	global $classes, $vendorParents;
	$chain = [$lower];
	$seen = [];
	while (true) {
		$cur = end($chain);
		if (isset($seen[$cur])) { break; }
		$seen[$cur] = true;
		$parent = $classes[$cur]['parent'] ?? ($vendorParents[$cur] ?? null);
		if ($parent === null) { break; }
		$chain[] = $parent;
	}
	return $chain;
}

function isA(?string $lower, string $base): bool
{
	return $lower !== null && in_array($base, ancestors($lower), true);
}

function classKind(?string $lower): string
{
	if ($lower === null) { return 'none'; }
	$a = ancestors($lower);
	$has = fn (string $b) => in_array($b, $a, true);
	if ($has('nette\application\ui\presenter')) { return 'presenter'; }
	if ($has('nette\forms\form') || $has('nette\forms\container')) { return 'form'; }
	if ($has('ublaboo\datagrid\datagrid') || $has('grido\grid')) { return 'grid'; }
	if ($has('nette\application\ui\control') || $has('nette\application\ui\component') || $has('nette\componentmodel\component')) { return 'control'; }
	if ($has('nextras\orm\mapper\dbal\dbalmapper') || $has('nextras\orm\mapper\mapper')) { return 'orm-mapper'; }
	if ($has('nextras\orm\repository\repository')) { return 'orm-repository'; }
	if ($has('leanmapper\repository')) { return 'leanmapper-repository'; }
	if ($has('nextras\orm\collection\functions\iquerybuilderfunction') || preg_match('~\\\\db\\\\functions\\\\~', $lower)) { return 'orm-function'; }
	if ($has('symfony\component\console\command\command')) { return 'console-command'; }
	$short = substr($lower, strrpos($lower, '\\') + 1);
	if (preg_match('~(facade)$~', $short)) { return 'facade'; }
	if (preg_match('~\\\\(cmd|query)\\\\~', $lower)) { return 'cqrs'; }
	if (preg_match('~factory$~', $short)) { return 'factory'; }
	return 'other-class';
}

function typeNames(?Node $type): array
{
	if ($type === null) { return []; }
	if ($type instanceof Node\NullableType) { return typeNames($type->type); }
	if ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
		return array_merge(...array_map('typeNames', $type->types));
	}
	if ($type instanceof Node\Name) { return [strtolower($type->toString())]; }
	return [];
}

function useMap(array $ast): array
{
	static $memo;
	$id = spl_object_id($ast[0] ?? new stdClass());
	if (isset($memo[$id])) { return $memo[$id]; }
	$map = [];
	foreach ((new NodeFinder())->findInstanceOf($ast, Stmt\UseUse::class) as $u) {
		$map[strtolower($u->getAlias()->toString())] = strtolower($u->name->toString());
	}
	return $memo[$id] = $map;
}

function docTypes(string $doc, array $uses, ?Node\Name $ns): array
{
	$out = [];
	foreach (explode('|', $doc) as $t) {
		$t = ltrim($t, '?');
		if ($t === '' || preg_match('~^(null|int|string|bool|array|mixed|float)~i', $t)) { continue; }
		$t = preg_replace('~[<\[].*$~', '', $t);
		if ($t[0] === '\\') { $out[] = strtolower(substr($t, 1)); continue; }
		$first = strtolower(explode('\\', $t)[0]);
		if (isset($uses[$first])) { $out[] = $uses[$first] . strtolower(substr($t, strlen($first))); continue; }
		$out[] = strtolower(($ns !== null && $ns->slice(0, -1) !== null ? $ns->slice(0, -1)->toString() . '\\' : '') . $t);
	}
	return $out;
}

function enclosingFunction(Node $n): ?Node
{
	for ($p = $n->getAttribute('parent'); $p !== null; $p = $p->getAttribute('parent')) {
		if ($p instanceof Stmt\ClassMethod || $p instanceof Stmt\Function_ || $p instanceof Expr\Closure || $p instanceof Expr\ArrowFunction) {
			return $p;
		}
	}
	return null;
}

function enclosingClass(Node $n): ?Stmt\ClassLike
{
	for ($p = $n->getAttribute('parent'); $p !== null; $p = $p->getAttribute('parent')) {
		if ($p instanceof Stmt\ClassLike) { return $p; }
	}
	return null;
}

function enclosingMethod(Node $n): ?Stmt\ClassMethod
{
	for ($p = $n->getAttribute('parent'); $p !== null; $p = $p->getAttribute('parent')) {
		if ($p instanceof Stmt\ClassMethod) { return $p; }
	}
	return null;
}

function bodyNodes(?Node $fn, array $ast): array
{
	return $fn === null ? $ast : ($fn instanceof Expr\ArrowFunction ? [$fn->expr] : ($fn->stmts ?? []));
}

// Statements of a body without nested functions.
function findInBody(?Node $fn, array $ast, string $class): array
{
	$out = [];
	$walk = function ($nodes) use (&$walk, &$out, $class) {
		foreach ($nodes instanceof Node ? [$nodes] : (is_array($nodes) ? $nodes : []) as $node) {
			if (!$node instanceof Node) { if (is_array($node)) { $walk($node); } continue; }
			if ($node instanceof Stmt\Function_ || $node instanceof Stmt\ClassLike || $node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction) {
				continue;
			}
			if ($node instanceof $class) { $out[] = $node; }
			foreach ($node->getSubNodeNames() as $sub) { $walk($node->$sub); }
		}
	};
	$walk(bodyNodes($fn, $ast));
	return $out;
}

// Is the node under a branch or a loop of its body, relative to the body itself.
function controlContext(Node $n, ?Node $fn): array
{
	$branch = 0;
	$loop = false;
	for ($c = $n, $p = $n->getAttribute('parent'); $p !== null && $p !== $fn; $c = $p, $p = $p->getAttribute('parent')) {
		if ($p instanceof Stmt\If_ || $p instanceof Stmt\ElseIf_ || $p instanceof Stmt\Else_ || $p instanceof Stmt\Case_
			|| $p instanceof Expr\Ternary || $p instanceof Expr\BinaryOp\Coalesce || $p instanceof Expr\Match_ || $p instanceof Stmt\Catch_) {
			if (!($p instanceof Stmt\If_ && $c === $p->cond) && !($p instanceof Stmt\ElseIf_ && $c === $p->cond)) { $branch++; }
		}
		if ($p instanceof Stmt\Foreach_ || $p instanceof Stmt\For_ || $p instanceof Stmt\While_ || $p instanceof Stmt\Do_) {
			if (!($p instanceof Stmt\Foreach_ && $c === $p->expr)) { $loop = true; }
		}
	}
	return [$branch, $loop];
}

$scriptGlobals = ['connection' => 'dibi\connection', 'db' => 'dibi\connection', 'dibi' => 'dibi\connection'];

// The classes an expression may be an object of, from syntax and declarations only.
function exprTypes(Expr $e, array $ctx, int $depth = 0): array
{
	global $classes, $finder, $scriptGlobals;
	if ($depth > 6) { return []; }
	if ($e instanceof Expr\Variable && $e->name === 'this') { return $ctx['class'] !== null ? [$ctx['class']] : []; }
	if ($e instanceof Expr\PropertyFetch && $e->var instanceof Expr\Variable && $e->var->name === 'this' && $e->name instanceof Node\Identifier) {
		foreach (ancestors($ctx['class'] ?? '') as $c) {
			if (isset($classes[$c]['props'][$e->name->toString()])) { return $classes[$c]['props'][$e->name->toString()]; }
		}
		if ($e->name->toString() === 'connection' && isA($ctx['class'], 'leanmapper\repository')) { return ['leanmapper\connection']; }
		if ($e->name->toString() === 'connection' && (isA($ctx['class'], 'nextras\orm\mapper\dbal\dbalmapper') || isA($ctx['class'], 'app\base\orm\basemapper'))) { return ['nextras\dbal\iconnection']; }
		return [];
	}
	if ($e instanceof Expr\New_ && $e->class instanceof Node\Name) { return [strtolower($e->class->toString())]; }
	if ($e instanceof Expr\StaticCall && $e->class instanceof Node\Name) {
		$cls = strtolower($e->class->toString());
		$m = $e->name instanceof Node\Identifier ? strtolower($e->name->toString()) : '';
		if (($cls === 'environment' && $m === 'getdb') || ($cls === 'dibi' && $m === 'getconnection')) { return ['dibi\connection']; }
		if ($cls === 'dibi' && in_array($m, ['select', 'update', 'insert', 'delete', 'command'], true)) { return ['dibi\fluent']; }
		return [];
	}
	if ($e instanceof Expr\MethodCall && $e->name instanceof Node\Identifier) {
		$m = strtolower($e->name->toString());
		$recv = exprTypes($e->var, $ctx, $depth + 1);
		foreach ($recv as $r) {
			if (isA($r, 'dibi\connection') && in_array($m, ['select', 'update', 'insert', 'delete', 'command'], true)) { return ['dibi\fluent']; }
			if (isA($r, 'dibi\fluent') && !in_array($m, ['fetch', 'fetchall', 'fetchsingle', 'fetchpairs', 'fetchassoc', 'execute', 'count', 'getiterator', 'test', '__tostring'], true)) { return ['dibi\fluent']; }
			if (isA($r, 'dibi\connection') && in_array($m, ['query', 'nativequery'], true)) { return ['dibi\result']; }
			if ((isA($r, 'nextras\dbal\connection') || isA($r, 'nextras\dbal\iconnection')) && $m === 'createquerybuilder') { return ['nextras\dbal\querybuilder\querybuilder']; }
			if (isA($r, 'nextras\dbal\querybuilder\querybuilder')) { return ['nextras\dbal\querybuilder\querybuilder']; }
		}
		if ($m === 'builder' && $e->var instanceof Expr\Variable && $e->var->name === 'this' && classKind($ctx['class']) === 'orm-mapper') {
			return ['nextras\dbal\querybuilder\querybuilder'];
		}
		if ($m === 'getconnection' || $m === 'getdb') {
			foreach ($recv as $r) { if (isA($r, 'leanmapper\repository') || in_array($r, ['nette\di\container'], true)) { return ['dibi\connection']; } }
		}
		return [];
	}
	if ($e instanceof Expr\Variable && is_string($e->name)) {
		static $memo = [];
		$name = $e->name;
		$fn = $ctx['fn'];
		$mkey = spl_object_id($fn ?? $ctx['ast'][0] ?? new stdClass()) . ':' . $name;
		if (array_key_exists($mkey, $memo)) { return $memo[$mkey] ?? []; }
		$memo[$mkey] = null;
		return $memo[$mkey] = (function () use ($e, $ctx, $depth, $name, $fn) { global $scriptGlobals;
		if ($fn instanceof Stmt\ClassMethod || $fn instanceof Stmt\Function_ || $fn instanceof Expr\Closure || $fn instanceof Expr\ArrowFunction) {
			foreach ($fn->params as $param) {
				if ($param->var instanceof Expr\Variable && $param->var->name === $name && $param->type !== null) { return typeNames($param->type); }
			}
		}
		// inline @var
		foreach (findInBody($fn, $ctx['ast'], Stmt::class) as $stmt) {
			$doc = $stmt->getDocComment();
			if ($doc !== null && preg_match('~@var\s+([^\s]+)\s+\$' . preg_quote($name, '~') . '\b~', $doc->getText(), $m)) {
				return docTypes($m[1], useMap($ctx['ast']), null);
			}
		}
		$types = [];
		foreach (findInBody($fn, $ctx['ast'], Expr\Assign::class) as $as) {
			if ($as->var instanceof Expr\Variable && $as->var->name === $name && $as->expr !== $e) {
				$types = array_merge($types, exprTypes($as->expr, $ctx, $depth + 1));
			}
		}
		if ($types === [] && $fn instanceof Expr\Closure) {
			foreach ($fn->uses as $use) {
				if ($use->var->name === $name) {
					$outer = enclosingFunction($fn);
					return exprTypes($e, ['fn' => $outer] + $ctx, $depth + 1);
				}
			}
		}
		if ($types === [] && ($fn === null || $fn instanceof Stmt\Function_) && isset($scriptGlobals[$name]) && $ctx['area'] !== 'app') {
			return [$scriptGlobals[$name]];
		}
		return array_values(array_unique($types));
		})();
	}
	return [];
}

function driverOf(array $types): ?string
{
	foreach ($types as $t) {
		if (isA($t, 'leanmapper\connection')) { return 'dibi-connection(leanmapper)'; }
		if (isA($t, 'dibi\connection') || $t === 'dibi\iconnection') { return 'dibi-connection'; }
		if (isA($t, 'dibi\fluent')) { return 'dibi-fluent'; }
		if (isA($t, 'nextras\dbal\connection') || $t === 'nextras\dbal\iconnection') { return 'dbal-connection'; }
		if ($t === 'nextras\dbal\querybuilder\querybuilder') { return 'dbal-builder'; }
		if ($t === 'mysqli') { return 'mysqli'; }
		if ($t === 'pdo') { return 'pdo'; }
		if (isA($t, 'nextras\orm\repository\repository') || isA($t, 'app\base\orm\baserepository')) { return 'orm-repository'; }
		if (in_array($t, ['nextras\orm\collection\icollection', 'nextras\orm\collection\dbalcollection'], true)) { return 'orm-collection'; }
		if (isA($t, 'leanmapper\repository')) { return 'leanmapper-repository'; }
	}
	return null;
}

// How a string expression is built. Returns flags.
function stringShape(Expr $e, array $ctx, int $depth = 0, array &$seen = []): array
{
	global $classes;
	$f = ['literal' => 0, 'concat' => 0, 'branches' => 0, 'loop' => 0, 'across' => [], 'runtime' => [], 'interp' => 0, 'modifiers' => []];
	$merge = function (array $o) use (&$f) {
		foreach (['literal', 'concat', 'interp'] as $k) { $f[$k] = max($f[$k], $o[$k]); }
		$f['branches'] += $o['branches'];
		$f['loop'] = max($f['loop'], $o['loop']);
		$f['across'] = array_merge($f['across'], $o['across']);
		$f['runtime'] = array_merge($f['runtime'], $o['runtime']);
		$f['modifiers'] = array_merge($f['modifiers'], $o['modifiers']);
	};
	if ($depth > 8) { $f['across'][] = 'deep'; return $f; }
	if ($e instanceof Scalar\String_) {
		$f['literal'] = 1;
		preg_match_all('#%(sql|and|or|ex|if|else|end|n|in|l|by|v|a|m|i|s|b|f|d|t|u|lmt|ofs|like~|~like|~like~|table|column)\b#i', $e->value, $m);
		$f['modifiers'] = $m[1];
		return $f;
	}
	if ($e instanceof Scalar\InterpolatedString) {
		$f['literal'] = 1;
		$f['interp'] = 1;
		foreach ($e->parts as $part) {
			if ($part instanceof Node\InterpolatedStringPart) {
				preg_match_all('~%(sql|and|or|ex|if|n|in|l|by|v|a|m|i|s)\b~i', $part->value, $m);
				$f['modifiers'] = array_merge($f['modifiers'], $m[1]);
			} else {
				$f['runtime'][] = pieceKind($part);
			}
		}
		return $f;
	}
	if ($e instanceof Expr\ClassConstFetch || $e instanceof Expr\ConstFetch || $e instanceof Scalar\MagicConst) { $f['literal'] = 1; return $f; }
	if ($e instanceof Expr\BinaryOp\Concat) {
		$merge(stringShape($e->left, $ctx, $depth + 1, $seen));
		$merge(stringShape($e->right, $ctx, $depth + 1, $seen));
		$f['concat'] = 1;
		return $f;
	}
	if ($e instanceof Expr\Ternary) {
		$merge(stringShape($e->if ?? $e->cond, $ctx, $depth + 1, $seen));
		$merge(stringShape($e->else, $ctx, $depth + 1, $seen));
		$f['branches'] += 1;
		return $f;
	}
	if ($e instanceof Expr\Cast\Int_ || $e instanceof Expr\Cast\Double) { $f['runtime'][] = 'int-cast'; return $f; }
	if ($e instanceof Expr\FuncCall && $e->name instanceof Node\Name) {
		$fn = strtolower($e->name->toString());
		if (in_array($fn, ['implode', 'join'], true)) { $f['runtime'][] = 'implode'; return $f; }
		if (in_array($fn, ['intval', 'floatval', 'count', 'strlen'], true)) { $f['runtime'][] = 'int-cast'; return $f; }
		if (in_array($fn, ['sprintf', 'vsprintf'], true)) {
			if (isset($e->args[0])) { $merge(stringShape($e->args[0]->value, $ctx, $depth + 1, $seen)); }
			foreach (array_slice($e->args, 1) as $a) { $f['runtime'][] = pieceKind($a->value); }
			$f['concat'] = 1;
			return $f;
		}
		$f['across'][] = 'function-call';
		$f['runtime'][] = 'call';
		return $f;
	}
	if ($e instanceof Expr\MethodCall || $e instanceof Expr\StaticCall || $e instanceof Expr\NullsafeMethodCall) {
		// One level: a first-party method of the same class returning only literals.
		if ($e instanceof Expr\MethodCall && $e->var instanceof Expr\Variable && $e->var->name === 'this' && $e->name instanceof Node\Identifier) {
			$f['across'][] = 'own-method';
			$literalOnly = ownMethodReturnsLiteral($ctx['class'], strtolower($e->name->toString()));
			if ($literalOnly === true) { $f['literal'] = 1; return $f; }
			$f['runtime'][] = 'call';
			return $f;
		}
		$f['across'][] = 'other-call';
		$f['runtime'][] = 'call';
		return $f;
	}
	if ($e instanceof Expr\PropertyFetch || $e instanceof Expr\StaticPropertyFetch) { $f['across'][] = 'property'; $f['runtime'][] = 'property'; return $f; }
	if ($e instanceof Expr\ArrayDimFetch) {
		$base = $e;
		while ($base instanceof Expr\ArrayDimFetch) { $base = $base->var; }
		if ($base instanceof Expr\Variable && in_array($base->name, ['_GET', '_POST', '_REQUEST', '_COOKIE', '_SESSION', '_SERVER'], true)) {
			$f['runtime'][] = 'superglobal';
			return $f;
		}
		$f['runtime'][] = 'array-element';
		return $f;
	}
	if ($e instanceof Expr\Variable && is_string($e->name)) {
		$name = $e->name;
		$key = spl_object_id($ctx['fn'] ?? (object) []) . ':' . $name;
		if (isset($seen[$key])) { return $f; }
		$seen[$key] = true;
		$fn = $ctx['fn'];
		if ($fn !== null && !$fn instanceof Stmt\ClassLike) {
			foreach ($fn->params ?? [] as $param) {
				if ($param->var instanceof Expr\Variable && $param->var->name === $name) {
					$f['across'][] = 'parameter';
					$f['runtime'][] = 'parameter';
					return $f;
				}
			}
			if ($fn instanceof Expr\Closure) {
				foreach ($fn->uses as $use) {
					if ($use->var->name === $name) { $f['across'][] = 'closure-use'; $f['runtime'][] = 'closure-use'; return $f; }
				}
			}
		}
		$assigns = 0;
		foreach (findInBody($fn, $ctx['ast'], Expr::class) as $as) {
			if (($as instanceof Expr\Assign || $as instanceof Expr\AssignOp\Concat || $as instanceof Expr\AssignOp\Coalesce) && $as->var instanceof Expr\Variable && $as->var->name === $name) {
				$assigns++;
				[$b, $l] = controlContext($as, $fn);
				$sub = stringShape($as->expr, $ctx, $depth + 1, $seen);
				$merge($sub);
				if ($as instanceof Expr\AssignOp\Concat) { $f['concat'] = 1; }
				if ($b > 0) { $f['branches'] += 1; }
				if ($l) { $f['loop'] = 1; }
			}
			if ($as instanceof Expr\List_ || $as instanceof Expr\Array_) {
				continue;
			}
		}
		if ($assigns === 0) {
			// foreach value, global, include-provided
			foreach (findInBody($fn, $ctx['ast'], Stmt\Foreach_::class) as $fe) {
				if ($fe->valueVar instanceof Expr\Variable && $fe->valueVar->name === $name) { $f['runtime'][] = 'foreach-value'; $f['loop'] = 1; return $f; }
			}
			$f['across'][] = $fn === null ? 'script-scope' : 'unassigned';
			$f['runtime'][] = 'unassigned';
		}
		if ($assigns > 1) { $f['concat'] = max($f['concat'], 1); }
		return $f;
	}
	$f['runtime'][] = 'other:' . (new ReflectionClass($e))->getShortName();
	return $f;
}

function pieceKind(Expr $e): string
{
	if ($e instanceof Expr\Cast\Int_ || ($e instanceof Expr\FuncCall && $e->name instanceof Node\Name && in_array(strtolower($e->name->toString()), ['intval', 'count'], true))) { return 'int-cast'; }
	if ($e instanceof Expr\ArrayDimFetch) {
		$base = $e;
		while ($base instanceof Expr\ArrayDimFetch) { $base = $base->var; }
		if ($base instanceof Expr\Variable && in_array($base->name, ['_GET', '_POST', '_REQUEST', '_COOKIE', '_SESSION'], true)) { return 'superglobal'; }
		return 'array-element';
	}
	if ($e instanceof Expr\FuncCall && $e->name instanceof Node\Name && in_array(strtolower($e->name->toString()), ['implode', 'join'], true)) { return 'implode'; }
	if ($e instanceof Expr\Variable) { return 'variable'; }
	if ($e instanceof Expr\PropertyFetch) { return 'property'; }
	if ($e instanceof Expr\MethodCall || $e instanceof Expr\StaticCall || $e instanceof Expr\FuncCall) { return 'call'; }
	return 'other';
}

function ownMethodReturnsLiteral(?string $class, string $method): ?bool
{
	global $classes, $asts, $finder;
	foreach (ancestors($class ?? '') as $c) {
		if (!isset($classes[$c]) || !in_array($method, $classes[$c]['methods'], true)) { continue; }
		foreach ($finder->findInstanceOf($asts[$classes[$c]['file']], Stmt\ClassMethod::class) as $m) {
			if (strtolower($m->name->toString()) !== $method) { continue; }
			$ok = true;
			foreach ($finder->findInstanceOf($m->stmts ?? [], Stmt\Return_::class) as $r) {
				if (!$r->expr instanceof Scalar\String_ && !$r->expr instanceof Expr\ClassConstFetch) { $ok = false; }
			}
			return $ok;
		}
	}
	return null;
}

function primary(array $s): string
{
	$rt = array_values(array_filter($s['runtime'], fn ($k) => $k !== 'int-cast'));
	if (in_array('superglobal', $s['runtime'], true)) { return '5 runtime: user input in SQL text'; }
	if ($s['across'] !== [] ) { return '3 across bodies (parameter, property, call, script scope)'; }
	if ($rt !== []) { return '5 runtime value in SQL text (local variable not literal)'; }
	if ($s['loop']) { return '4 built in a loop'; }
	if ($s['branches'] > 0) { return '2b same body, conditional (' . min($s['branches'], 5) . ($s['branches'] >= 5 ? '+' : '') . ' branch pieces)'; }
	if ($s['concat'] || in_array('int-cast', $s['runtime'], true) || $s['interp']) { return '2a same body, concatenated'; }
	return '1 literal at the call site';
}

$dibiSqlMethods = ['query', 'fetch', 'fetchall', 'fetchsingle', 'fetchpairs', 'nativequery', 'datasource', 'translate', 'test'];
$dibiFluentStarts = ['select', 'update', 'insert', 'delete', 'command'];
$fluentSqlMethods = ['select', 'from', 'where', 'and', 'or', 'join', 'innerjoin', 'leftjoin', 'rightjoin', 'on', 'orderby', 'groupby', 'having', 'as', 'set', 'limit', 'offset', 'using', 'setflag', 'values'];
$ormMethods = ['findby', 'getby', 'getbychecked', 'findall', 'findbyid', 'findbyids', 'getbyid', 'getbyidchecked'];

$sites = [];
foreach ($asts as $file => $ast) {
	$rel = substr($file, strlen($root) + 1);
	$area = explode('/', $rel)[0];
	if (substr($area, -4) === '.php') { $area = 'root-scripts'; }
	foreach ($finder->find($ast, fn ($n) => $n instanceof Expr\MethodCall || $n instanceof Expr\StaticCall || $n instanceof Expr\FuncCall || $n instanceof Expr\New_) as $call) {
		$fn = enclosingFunction($call);
		$cls = enclosingClass($call);
		$clsName = $cls !== null && $cls->namespacedName !== null ? strtolower($cls->namespacedName->toString()) : null;
		$ctx = ['fn' => $fn, 'class' => $clsName, 'ast' => $ast, 'area' => $area];
		$kind = null;
		$method = null;
		if ($call instanceof Expr\FuncCall && $call->name instanceof Node\Name && preg_match('~^mysqli?_~i', $call->name->toString())) {
			$kind = 'mysqli-function';
			$method = strtolower($call->name->toString());
		} elseif ($call instanceof Expr\New_ && $call->class instanceof Node\Name && in_array(strtolower($call->class->toString()), ['mysqli', 'pdo'], true)) {
			$kind = 'raw-connection';
			$method = 'new ' . $call->class->toString();
		} elseif ($call instanceof Expr\StaticCall && $call->class instanceof Node\Name && strtolower($call->class->toString()) === 'dibi' && $call->name instanceof Node\Identifier) {
			$m = strtolower($call->name->toString());
			if (in_array($m, $dibiSqlMethods, true)) { $kind = 'dibi-connection'; $method = $m; }
			elseif (in_array($m, $dibiFluentStarts, true)) { $kind = 'dibi-fluent-start'; $method = $m; }
		} elseif ($call instanceof Expr\MethodCall && $call->name instanceof Node\Identifier) {
			$m = strtolower($call->name->toString());
			$leanMethods = ['find', 'fluentbyid', 'findby', 'fluentby', 'findall', 'fluentall', 'fetch', 'getbyid', 'getbyidchecked', 'fetchentities', 'fetchentitiesby', 'fetchby', 'fetchall', 'insert', 'update', 'delete', 'persist', 'persistandflush', 'removeandflush'];
			if (!in_array($m, array_merge($dibiSqlMethods, $dibiFluentStarts, $ormMethods, $leanMethods, ['queryargs', 'createquerybuilder', 'builder', 'real_query', 'multi_query', 'prepare', 'exec']), true)) { continue; }
			$driver = driverOf(exprTypes($call->var, $ctx));
			if ($m === 'builder' && $driver === null && $call->var instanceof Expr\Variable && $call->var->name === 'this' && classKind($clsName) === 'orm-mapper') {
				$driver = 'dbal-builder-start';
			}
			if ($driver === null) {
				$vn = $call->var instanceof Expr\Variable ? $call->var->name : ($call->var instanceof Expr\PropertyFetch && $call->var->name instanceof Node\Identifier ? $call->var->name->toString() : null);
				if (in_array($m, array_merge($dibiSqlMethods, $dibiFluentStarts), true) && in_array($vn, ['connection', 'db', 'dibi', 'kodapConnection'], true)) {
					$driver = 'unresolved-connection';
				} elseif (in_array($m, $ormMethods, true) && is_string($vn) && preg_match('~Repository$~i', $vn)) {
					$driver = 'orm-repository?';
				} else {
					continue;
				}
			}
			$method = $m;
			if (in_array($driver, ['dibi-connection', 'dibi-connection(leanmapper)', 'unresolved-connection'], true)) {
				$kind = in_array($m, $dibiSqlMethods, true) ? $driver : (in_array($m, $dibiFluentStarts, true) ? $driver . ':fluent-start' : null);
			} elseif ($driver === 'dbal-connection') {
				$kind = in_array($m, ['query', 'queryargs'], true) ? 'dbal-connection' : ($m === 'createquerybuilder' ? 'dbal-builder-start' : null);
			} elseif ($driver === 'dbal-builder-start') {
				$kind = 'dbal-builder-start';
			} elseif (in_array($driver, ['orm-repository', 'orm-collection', 'orm-repository?'], true)) {
				$kind = in_array($m, $ormMethods, true) ? $driver : null;
			} elseif ($driver === 'leanmapper-repository') {
				$kind = in_array($m, $leanMethods, true) ? 'leanmapper-repository' : null;
			} elseif ($driver === 'mysqli' || $driver === 'pdo') {
				$kind = 'raw-' . $driver;
			}
			if ($kind === null) { continue; }
		} else {
			continue;
		}
		if ($kind === null) { continue; }

		// Body kind.
		$methodNode = enclosingMethod($call);
		$methodName = $methodNode !== null ? $methodNode->name->toString() : null;
		$ck = classKind($clsName);
		if ($cls === null) {
			$body = $fn === null ? 'script top level' : ($fn instanceof Stmt\Function_ ? 'function in a script file' : 'closure in a script');
		} else {
			$life = $methodName !== null && preg_match('~^(startup|beforeRender|afterRender|shutdown|action[A-Z]|render[A-Z]?|handle[A-Z]|createComponent[A-Z]|__construct|inject[A-Z])~', $methodName) ? 'lifecycle/factory method' : 'other method';
			$body = $ck . ': ' . ($fn instanceof Expr\Closure || $fn instanceof Expr\ArrowFunction ? 'closure in ' : '') . $life;
		}

		$site = ['fn' => $fn !== null ? $fn->getStartLine() : 0, 'file' => $rel, 'line' => $call->getStartLine(), 'area' => $area, 'kind' => $kind, 'method' => $method, 'body' => $body, 'classKind' => $ck];

		// Shape of the SQL or the conditions.
		$args = $call instanceof Expr\New_ || $call instanceof Expr\FuncCall || $call instanceof Expr\MethodCall || $call instanceof Expr\StaticCall ? $call->args : [];
		$first = isset($args[0]) && $args[0] instanceof Node\Arg ? $args[0]->value : null;
		if (in_array($kind, ['dibi-connection', 'dibi-connection(leanmapper)', 'unresolved-connection', 'dbal-connection'], true) || (preg_match('~:fluent-start$~', $kind) && $first !== null && !in_array($method, ['insert', 'update', 'delete'], true))) {
			if ($first instanceof Expr\Array_) {
				$site['shape'] = 'array-call form';
				$el0 = $first->items[0]->value ?? null;
				$s = $el0 instanceof Expr ? stringShape($el0, $ctx) : null;
			} elseif ($first !== null && !$first->getAttribute('unpack')) {
				$s = stringShape($first, $ctx);
			} else {
				$s = null;
			}
			if ($s !== null) {
				$site['shape'] = primary($s);
				$site['modifiers'] = array_values(array_unique(array_map('strtolower', $s['modifiers'])));
				$site['runtime'] = array_values(array_unique($s['runtime']));
			}
			if (isset($args[0]) && $args[0] instanceof Node\Arg && $args[0]->unpack) { $site['shape'] = '3 across bodies (unpacked arguments)'; }
			$site['arrayArgs'] = count(array_filter(array_slice($args, 1), fn ($a) => $a instanceof Node\Arg && $a->value instanceof Expr\Array_));
		}
		if (preg_match('~fluent-start|dbal-builder-start~', $kind)) {
			$site['builder'] = builderShape($call, $ctx);
		}
		if (in_array($kind, ['orm-repository', 'orm-collection', 'orm-repository?', 'leanmapper-repository'], true) && in_array($method, ['findby', 'getby', 'getbychecked', 'fluentby', 'fetchby', 'fetchentitiesby'], true)) {
			$site['shape'] = $first === null ? 'no argument' : ormShape($first, $ctx);
			if ($first instanceof Expr\Array_) {
				$hops = 0; $ops = 0;
				foreach ($first->items as $it) {
					if ($it !== null && $it->key instanceof Scalar\String_) {
						if (strpos($it->key->value, '->') !== false) { $hops++; }
						if (preg_match('#(>=|<=|!=|>|<|~)$#', $it->key->value)) { $ops++; }
					}
				}
				$site['hops'] = $hops;
				$site['operators'] = $ops;
			}
		}
		$sites[] = $site;
	}
}

// What happens to a fluent builder after its creating call: chained only, kept in a local and changed later (under
// branches, in loops), handed to another call, returned, stored.
function builderShape(Expr $start, array $ctx): array
{
	global $finder;
	$top = $start;
	$chainCalls = 0;
	while (($p = $top->getAttribute('parent')) instanceof Expr\MethodCall && $p->var === $top) { $top = $p; $chainCalls++; }
	$p = $top->getAttribute('parent');
	$r = ['chain' => $chainCalls, 'local' => null, 'laterCalls' => 0, 'branchCalls' => 0, 'loopCalls' => 0, 'handed' => [], 'returned' => false, 'stored' => false, 'terminal' => null];
	$last = $top instanceof Expr\MethodCall && $top->name instanceof Node\Identifier ? strtolower($top->name->toString()) : null;
	if (in_array($last, ['fetch', 'fetchall', 'fetchsingle', 'fetchpairs', 'fetchassoc', 'execute', 'count', 'test', 'getrowcount'], true)) { $r['terminal'] = 'same expression'; }
	if ($r['terminal'] !== null) {
		$r['resultTo'] = $p instanceof Stmt\Return_ ? 'returned' : ($p instanceof Expr\Assign ? 'assigned' : 'used');
	} elseif ($p instanceof Expr\Assign && $p->var instanceof Expr\Variable && is_string($p->var->name)) {
		$r['local'] = $p->var->name;
	} elseif ($p instanceof Expr\Assign && $p->var instanceof Expr\PropertyFetch) {
		$r['stored'] = true;
	} elseif ($p instanceof Stmt\Return_ || $p instanceof Expr\ArrowFunction) {
		$r['returned'] = true;
	} elseif ($p instanceof Node\Arg) {
		$call = $p->getAttribute('parent');
		$r['handed'][] = handedTo($call);
	}
	$r['fragments'] = [];
	for ($c = $start->getAttribute('parent'), $prev = $start; $c instanceof Expr\MethodCall && $c->var === $prev; $prev = $c, $c = $c->getAttribute('parent')) {
		$r['fragments'][] = fragmentShape($c, $ctx);
	}
	if ($r['local'] !== null) {
		$name = $r['local'];
		$fn = $ctx['fn'];
		$until = PHP_INT_MAX;
		foreach (findInBody($fn, $ctx['ast'], Expr\Assign::class) as $as) {
			if ($as->var instanceof Expr\Variable && $as->var->name === $name && $as->getStartFilePos() > $start->getEndFilePos()
				&& !($as->expr instanceof Expr\MethodCall && $as->expr->var instanceof Expr\Variable && $as->expr->var->name === $name)) {
				$until = min($until, $as->getStartFilePos());
			}
		}
		foreach (findInBody($fn, $ctx['ast'], Expr\Variable::class) as $v) {
			if ($v->name !== $name || $v->getStartFilePos() <= $start->getEndFilePos() || $v->getStartFilePos() >= $until) { continue; }
			$vp = $v->getAttribute('parent');
			if ($vp instanceof Expr\MethodCall && $vp->var === $v) {
				$r['laterCalls']++;
				for ($c = $vp, $prev = $v; $c instanceof Expr\MethodCall && $c->var === $prev; $prev = $c, $c = $c->getAttribute('parent')) {
					$r['fragments'][] = fragmentShape($c, $ctx);
				}
				[$b, $l] = controlContext($vp, $fn);
				if ($b > 0) { $r['branchCalls']++; }
				if ($l) { $r['loopCalls']++; }
			} elseif ($vp instanceof Node\Arg) {
				$r['handed'][] = handedTo($vp->getAttribute('parent'));
			} elseif ($vp instanceof Stmt\Return_) {
				$r['returned'] = true;
			} elseif ($vp instanceof Expr\Assign && $vp->expr === $v && $vp->var instanceof Expr\PropertyFetch) {
				$r['stored'] = true;
			} elseif ($vp instanceof Stmt\Foreach_ && $vp->expr === $v) {
				$r['terminal'] = $r['terminal'] ?? 'iterated';
			} elseif ($vp instanceof Expr\ClosureUse) {
				$r['handed'][] = 'captured by a closure';
			}
		}
	}
	$r['handed'] = array_values(array_unique($r['handed']));
	return $r;
}

function fragmentShape(Expr\MethodCall $c, array $ctx): ?string
{
	global $fluentSqlMethods;
	if (!$c->name instanceof Node\Identifier || !in_array(strtolower($c->name->toString()), $fluentSqlMethods, true)) { return null; }
	$a = $c->args[0] ?? null;
	if (!$a instanceof Node\Arg) { return null; }
	if ($a->value instanceof Expr\Array_) { return 'array as conditions/values'; }
	$s = stringShape($a->value, $ctx);
	if (count(array_filter($s['modifiers'], fn ($m) => in_array(strtolower($m), ['and', 'or', 'sql', 'ex'], true))) > 0) { $p = primary($s); return $p . ' [%and/%or/%sql/%ex]'; }
	return primary($s);
}

function handedTo($call): string
{
	if ($call instanceof Expr\MethodCall && $call->name instanceof Node\Identifier) {
		$m = $call->name->toString();
		if ($call->var instanceof Expr\Variable && $call->var->name === 'this') { return 'own method'; }
		if (in_array(strtolower($m), ['setdatasource', 'setprimarykey'], true)) { return 'data grid (' . $m . ')'; }
		return 'method of another object';
	}
	if ($call instanceof Expr\StaticCall) { return 'static method'; }
	if ($call instanceof Expr\FuncCall) { return 'function'; }
	if ($call instanceof Expr\New_) { return 'constructor'; }
	return 'other';
}

function ormShape(Expr $e, array $ctx): string
{
	if ($e instanceof Expr\Array_) {
		foreach ($e->items as $it) {
			if ($it === null) { continue; }
			if ($it->key !== null && !$it->key instanceof Scalar\String_ && !$it->key instanceof Expr\ClassConstFetch && !$it->key instanceof Scalar\Int_) { return '5 array literal, computed key'; }
			if ($it->unpack) { return '3 array literal with spread'; }
		}
		return '1 array literal at the call site';
	}
	if ($e instanceof Expr\Variable && is_string($e->name)) {
		$fn = $ctx['fn'];
		foreach ($fn->params ?? [] as $param) {
			if ($param->var instanceof Expr\Variable && $param->var->name === $e->name) { return '3 across bodies (parameter)'; }
		}
		$branch = 0; $loop = false; $n = 0; $call = false;
		foreach (findInBody($fn, $ctx['ast'], Expr\Assign::class) as $as) {
			$target = $as->var;
			while ($target instanceof Expr\ArrayDimFetch) { $target = $target->var; }
			if ($target instanceof Expr\Variable && $target->name === $e->name) {
				$n++;
				[$b, $l] = controlContext($as, $fn);
				$branch += $b > 0 ? 1 : 0;
				$loop = $loop || $l;
				if ($as->var === $target && !$as->expr instanceof Expr\Array_) { $call = true; }
			}
		}
		if ($call) { return '3 across bodies (call result)'; }
		if ($loop) { return '4 built in a loop'; }
		if ($branch > 0) { return '2b same body, conditional'; }
		return $n > 0 ? '2a same body, assembled' : '3 across bodies (unassigned)';
	}
	return '3 across bodies (' . (new ReflectionClass($e))->getShortName() . ')';
}

// Report.
$by = function (callable $key) use ($sites) {
	$out = [];
	foreach ($sites as $s) { $k = $key($s); if ($k === null) { continue; } $out[$k] = ($out[$k] ?? 0) + 1; }
	ksort($out);
	return $out;
};
$table = function (string $title, array $rows) {
	echo "\n## $title\n";
	foreach ($rows as $k => $v) { printf("%7d  %s\n", $v, $k); }
};
$table('sites by kind and area', $by(fn ($s) => str_pad($s['kind'], 40) . $s['area']));
$table('SQL-string shape by family', $by(fn ($s) => isset($s['shape']) && !preg_match('~^(orm|leanmapper)~', $s['kind']) ? str_pad(preg_replace('~:fluent-start~', ' (fluent start with SQL)', preg_replace('~\(leanmapper\)|unresolved-~', '', $s['kind'])), 40) . $s['shape'] : null));
$table('SQL-string shape by area (dibi+dbal string sites)', $by(fn ($s) => isset($s['shape']) && !preg_match('~^(orm|leanmapper)~', $s['kind']) ? str_pad($s['area'], 14) . $s['shape'] : null));
$table('runtime pieces in SQL text (sites having each)', (function () use ($sites) { $o = []; foreach ($sites as $s) { foreach ($s['runtime'] ?? [] as $r) { $o[$r] = ($o[$r] ?? 0) + 1; } } ksort($o); return $o; })());
$table('dibi modifiers in literal fragments (sites using each)', (function () use ($sites) { $o = []; foreach ($sites as $s) { foreach ($s['modifiers'] ?? [] as $r) { $o['%' . $r] = ($o['%' . $r] ?? 0) + 1; } } arsort($o); return $o; })());
$table('string sites with array arguments', $by(fn ($s) => isset($s['arrayArgs']) && $s['arrayArgs'] > 0 ? $s['area'] : null));
$table('fluent/builder starts: what happens to the builder', $by(function ($s) {
	if (!isset($s['builder'])) { return null; }
	$b = $s['builder'];
	$parts = [];
	if ($b['terminal'] === 'same expression' && $b['local'] === null) { $parts[] = 'one expression'; }
	if ($b['local'] !== null) { $parts[] = 'local'; }
	if ($b['laterCalls'] > 0) { $parts[] = 'changed later'; }
	if ($b['branchCalls'] > 0) { $parts[] = 'under branches'; }
	if ($b['loopCalls'] > 0) { $parts[] = 'in a loop'; }
	if ($b['handed'] !== []) { $parts[] = 'handed: ' . implode(', ', $b['handed']); }
	if ($b['returned']) { $parts[] = 'returned'; }
	if ($b['stored']) { $parts[] = 'stored in a property'; }
	return implode(' + ', $parts === [] ? ['other'] : $parts);
}));
$table('fluent/builder starts: conditional calls per builder (branchCalls)', $by(fn ($s) => isset($s['builder']) && $s['builder']['local'] !== null ? 'branch calls ' . min($s['builder']['branchCalls'], 6) . ($s['builder']['branchCalls'] >= 6 ? '+' : '') : null));
$table('fluent/builder fragment arguments (where/and/or/orderBy/select/from/join/...)', (function () use ($sites) { $o = []; foreach ($sites as $s) { foreach ($s['builder']['fragments'] ?? [] as $f) { if ($f === null) { continue; } $o[str_pad($s['area'], 9) . $f] = ($o[str_pad($s['area'], 9) . $f] ?? 0) + 1; } } ksort($o); return $o; })());
$table('ORM findBy/getBy argument shape', $by(fn ($s) => preg_match('~^orm~', $s['kind']) && isset($s['shape']) ? $s['shape'] : null));
$table('LeanMapper repository helper calls by method', $by(fn ($s) => $s['kind'] === 'leanmapper-repository' ? str_pad($s['method'], 18) . $s['area'] : null));
$table('LeanMapper condition-array argument shape', $by(fn ($s) => $s['kind'] === 'leanmapper-repository' && isset($s['shape']) ? $s['shape'] : null));
$table('ORM array literals with -> hops / operator suffixes', $by(fn ($s) => isset($s['hops']) ? 'hops ' . ($s['hops'] > 0 ? 'yes' : 'no') . ', operators ' . ($s['operators'] > 0 ? 'yes' : 'no') : null));
$table('sites by body kind', $by(fn ($s) => $s['body']));
$table('sites by class kind and area', $by(fn ($s) => str_pad($s['classKind'], 24) . $s['area']));

if ($jsonOut !== null) { file_put_contents($jsonOut, json_encode($sites, JSON_PRETTY_PRINT)); }
```

`coverage.php`:

```php
<?php
// Usage: php coverage.php <app root> sites.json; lines calling ->query( / ->select( / ->findBy( / ->getBy( that sites.php did not count, by receiver text.
[$_, $root, $json] = $argv;
$have = [];
foreach (json_decode(file_get_contents($json), true) as $s) { $have[$s['file'] . ':' . $s['line']] = true; }
$missed = [];
foreach (['app', 'content', 'libs', 'template'] as $d) {
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if (substr($f, -4) !== '.php') continue;
		foreach (file($f) as $i => $line) {
			if (preg_match_all('~(\$[\w>-]+?)->(query|select|findBy|getBy)\(~', $line, $m, PREG_SET_ORDER)) {
				$rel = substr($f, strlen($root) + 1);
				if (isset($have["$rel:" . ($i + 1)])) continue;
				foreach ($m as $mm) { $missed[$mm[2] . ' on ' . $mm[1]] = ($missed[$mm[2] . ' on ' . $mm[1]] ?? 0) + 1; }
			}
		}
	}
}
arsort($missed);
foreach (array_slice($missed, 0, 40) as $k => $v) printf("%5d %s\n", $v, $k);
echo array_sum($missed), " missed lines total\n";
```

`overlap.php`:

```php
<?php
// Usage: php overlap.php sites.json; cross-tabulates the sites of sites.php by whether an existing walk reaches their body
// and, for builders, by what happens to the builder.
$sites = json_decode(file_get_contents($argv[1]), true);
function walked(array $s): string {
	$b = $s['body'];
	if ($b === 'script top level' || $b === 'closure in a script') return 'B script (spaghetti walks it with PHPStan; the trace only for form reads)';
	if ($b === 'function in a script file') return 'C function in a script file (no walk of either library)';
	if (preg_match('~^(presenter|control|form|grid):~', $b)) return 'A renderer/component class (Latte, tree, forms traces)';
	return 'D model/facade/repository/command/other class (no walk)';
}
function fate(array $s): ?string {
	if (!isset($s['builder'])) return null;
	$b = $s['builder'];
	if ($b['returned'] || $b['stored']) return 'leaves the body (returned/stored)';
	if ($b['handed'] !== []) return 'handed to another body';
	if ($b['local'] !== null && $b['branchCalls'] + $b['loopCalls'] > 0) return 'kept in a local, changed under branches/loops';
	if ($b['local'] !== null && $b['laterCalls'] > 0) return 'kept in a local, changed later unconditionally';
	if ($b['local'] !== null) return 'kept in a local, not changed (fetched/iterated later)';
	return 'one expression';
}
$t = []; $f = []; $fa = []; $fam = [];
foreach ($sites as $s) {
	$w = walked($s);
	$t[$w][$s['area']] = ($t[$w][$s['area']] ?? 0) + 1;
	$family = $s['kind'] === 'leanmapper-repository' ? 'leanmapper helper' : (preg_match('~^dibi|^unresolved~', $s['kind']) ? (strpos($s['kind'], 'fluent') !== false ? 'dibi fluent' : 'dibi string') : (preg_match('~^dbal~', $s['kind']) ? 'nextras dbal' : (preg_match('~^orm~', $s['kind']) ? 'nextras orm' : 'raw')));
	$fam[$w][$family] = ($fam[$w][$family] ?? 0) + 1;
	if (($x = fate($s)) !== null) { $f[$x][$w[0]] = ($f[$x][$w[0]] ?? 0) + 1; $fa[$x][$s['area']] = ($fa[$x][$s['area']] ?? 0) + 1; }
}
ksort($t); echo "## sites by walk and area\n"; foreach ($t as $w => $a) { ksort($a); printf("%5d %s %s\n", array_sum($a), $w, json_encode($a)); }
ksort($fam); echo "\n## sites by walk and family\n"; foreach ($fam as $w => $a) { ksort($a); printf("%s %s\n", $w[0], json_encode($a)); }
ksort($f); echo "\n## builder fate by walk (A..D)\n"; foreach ($f as $x => $a) { ksort($a); printf("%5d %-55s %s\n", array_sum($a), $x, json_encode($a)); }
ksort($fa); echo "\n## builder fate by area\n"; foreach ($fa as $x => $a) { ksort($a); printf("%5d %-55s %s\n", array_sum($a), $x, json_encode($a)); }
```

`overlap-fns.php`:

```php
<?php
function walked(array $s): string {
	$b = $s['body'];
	if ($b === 'script top level' || $b === 'closure in a script') return 'B script (spaghetti walks it with PHPStan; the trace only for form reads)';
	if ($b === 'function in a script file') return 'C function in a script file (no walk of either library)';
	if (preg_match('~^(presenter|control|form|grid):~', $b)) return 'A renderer/component class (Latte, tree, forms traces)';
	return 'D model/facade/repository/command/other class (no walk)';
}
```

`bodies.php`:

```php
<?php
// Usage: php bodies.php sites.json; distinct bodies (file + start line of the enclosing function, 0 for a script's top
// level) holding query sites, per walk category, excluding the LeanMapper persistence helpers.
require __DIR__ . '/overlap-fns.php';
$b = []; $files = [];
foreach (json_decode(file_get_contents($argv[1]), true) as $s) {
	if ($s['kind'] === 'leanmapper-repository' && in_array($s['method'], ['persistandflush', 'removeandflush', 'insert', 'update', 'delete', 'getbyid', 'getbyidchecked', 'fetchentities'], true)) continue;
	$w = walked($s)[0];
	$b[$w][$s['file'] . ':' . $s['fn']] = true;
	$files[$w][$s['file']] = true;
}
ksort($b);
foreach ($b as $w => $x) printf("%s bodies %4d in %4d files\n", $w, count($x), count($files[$w]));
```

`handed.php`:

```php
<?php
// Usage: php handed.php <app root> <php-parser autoload> sites.json; for builders handed to another body, the callee's
// method or function name (from the source line), counted.
[$_, $root, $autoload, $json] = $argv;
require $autoload;
$parser = (new PhpParser\ParserFactory())->createForNewestSupportedVersion();
$out = [];
$byFile = [];
foreach (json_decode(file_get_contents($json), true) as $s) {
	if (!isset($s['builder']) || $s['builder']['handed'] === []) continue;
	$byFile[$s['file']][] = $s;
}
$finder = new PhpParser\NodeFinder();
foreach ($byFile as $file => $sites) {
	$ast = $parser->parse(file_get_contents("$root/$file"));
	foreach ($sites as $s) {
		$local = $s['builder']['local'];
		foreach ($finder->findInstanceOf($ast, PhpParser\Node\Expr\CallLike::class) as $call) {
			if ($call->getStartLine() < $s['line'] || $call instanceof PhpParser\Node\Expr\New_ && !$call->class instanceof PhpParser\Node\Name) continue;
			foreach ($call->getRawArgs() as $a) {
				if (!$a instanceof PhpParser\Node\Arg) continue;
				$v = $a->value;
				$hit = $local !== null ? ($v instanceof PhpParser\Node\Expr\Variable && $v->name === $local) : ($v->getStartLine() === $s['line']);
				if (!$hit) continue;
				$name = $call instanceof PhpParser\Node\Expr\FuncCall ? ($call->name instanceof PhpParser\Node\Name ? $call->name->toString() . '()' : 'dynamic()') : (property_exists($call, 'name') && $call->name instanceof PhpParser\Node\Identifier ? '->' . $call->name->toString() . '()' : 'new');
				$out[$name] = ($out[$name] ?? 0) + 1;
			}
		}
	}
}
arsort($out);
foreach (array_slice($out, 0, 30) as $k => $v) printf("%5d %s\n", $v, $k);
```

`baseline.php`:

```php
<?php
// Usage: php baseline.php <baseline.php>; sums baseline counts of the app.sql.* / app.orm.* identifiers per identifier and per top-level directory.
$entries = require $argv[1];
$entries = $entries['parameters']['ignoreErrors'] ?? $entries;
$sum = [];
foreach ($entries as $e) {
	$id = $e['identifier'] ?? '';
	if (!preg_match('~^app\.(sql|orm)~', $id)) continue;
	$path = preg_replace('~^.*?/\.\./~', '', $e['path'] ?? '?');
	$area = explode('/', $path)[0];
	$sum[$id][$area] = ($sum[$id][$area] ?? 0) + ($e['count'] ?? 1);
	$files[$id][$path] = true;
}
foreach ($sum as $id => $areas) { ksort($areas); echo $id, ' files=', count($files[$id]), ' ', json_encode($areas), "\n"; }
```

`entities.php`:

```php
<?php
// Usage: php entities.php <app root> <php-parser autoload>; counts first-party classes by vendor ancestor (ORM entities,
// LeanMapper entities and repositories, Nextras mappers and repositories) and @property annotations on entities.
[$_, $root, $autoload] = $argv;
require $autoload;
$parser = (new PhpParser\ParserFactory())->createForNewestSupportedVersion();
$parent = []; $props = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app", FilesystemIterator::SKIP_DOTS)) as $f) {
	if (substr($f, -4) !== '.php') continue;
	$ast = $parser->parse(file_get_contents($f));
	$t = new PhpParser\NodeTraverser(); $t->addVisitor(new PhpParser\NodeVisitor\NameResolver()); $ast = $t->traverse($ast);
	foreach ((new PhpParser\NodeFinder())->findInstanceOf($ast, PhpParser\Node\Stmt\Class_::class) as $c) {
		if ($c->namespacedName === null) continue;
		$n = strtolower($c->namespacedName->toString());
		$parent[$n] = $c->extends ? strtolower($c->extends->toString()) : null;
		$props[$n] = $c->getDocComment() ? preg_match_all('~@property(-read)?\s~', $c->getDocComment()->getText()) : 0;
	}
}
$bases = ['nextras\orm\entity\entity', 'leanmapper\entity', 'leanmapper\repository', 'nextras\orm\repository\repository', 'nextras\orm\mapper\dbal\dbalmapper'];
$count = array_fill_keys($bases, 0); $p = array_fill_keys($bases, 0);
foreach ($parent as $n => $_) {
	$seen = []; $cur = $n;
	while ($cur !== null && !isset($seen[$cur])) { $seen[$cur] = true; if (in_array($cur, $bases, true)) { $count[$cur]++; $p[$cur] += $props[$n]; break; } $cur = $parent[$cur] ?? null; }
}
foreach ($bases as $b) printf("%-40s %4d classes, %5d @property tags\n", $b, $count[$b], $p[$b]);
```

## Owner's decisions (2026-11-28)

Recorded after the study was read. Nothing here is built yet: phpstan-nette and phpstan-spaghetti go first.

- **The schema is read directly from the database.** The per-project `_<id>` tables are excluded by configuration. Support for several databases is an open question and not needed yet.
- **The same schema knowledge serves `nextras/orm-phpstan`**, for checking entities against the database schema.
- **The shape, in packages:**
  1. one repository that understands the database schema, independent of PHPStan; an ORM integration builds on it;
  2. one PHPStan extension that holds the general logic and implements the native connections and builders (PDO, mysqli);
  3. one PHPStan extension for Dibi; the consumer application's own safe-SQL rules move there;
  4. one PHPStan extension for nextras/dbal, with the same logic as the Dibi one.
- **`orisai/db-audit`** already analyses schema and data and has connection interfaces that may be separated out; it and the schema repository belong together.
- **A cheaper step taken first in the consumer application:** helper parameters that only ever receive literals are declared `literal-string`, which removes baselined non-literal-SQL findings without any trace.

### A reused variable starts a new query

Owner: "we often reuse one variable, like `$fluent` for another query in the legacy files. That re-assignment is where the trace should likely completely wipe tracing of that variable, so they don't mix".

This is what the tracing core already does for objects, and a query domain must keep it: a local is a name for a traced object, not the object. Assigning the variable binds the name to another object; everything recorded so far stays with the first object and nothing of it carries over. A read after the assignment sees only the second object's history. The forms domain pins this with a rebound form variable (`$form = new A; $form->addText('first'); $form = new A; $form['first']` reports that `first` does not exist).

Two cases need care in a query domain:

- **The same builder object, reset by a call.** `$fluent = $connection->select(...)` creates a new object, so the rule above applies. A builder that is reused through a method that clears it (`$fluent->removeClause('where')`, a `reset()`) is the same object: the domain's model of that method has to say what it removes.
- **A variable assigned in a branch or a loop.** After `if ($x) { $fluent = $connection->select('a'); }` the name may hold either object; reads see both histories as alternatives, never one merged query. In a loop that assigns the variable at its top, each iteration's object is separate.
