_: list

## Config

SMOKE_PATHS=tools/smoke/app.php tools/smoke/app-bootstrap.php

PHPUNIT_CONFIG=tools/phpunit.xml
TALLY=tools/tally/vendor/bin/tally
TALLY_CONFIG=tools/tally/tally.php
TALLY_ACCEPT_CONFIG=tools/tally/accept.php
BENCH_OUT ?= var/tally/current

LINT_PHP ?= php7.4

PROFILE ?=
ifeq ($(PROFILE),)
VENDOR_DIR=vendor
PROFILE_ENV=
# ParaTest does not read defaultTestSuite: without a suite it runs every one.
TESTS=--testsuite=all
PHPCS_CONFIG=tools/phpcs.xml
PHPCS_PREPARE=true
else
VENDOR_DIR=vendor-$(PROFILE)
PROFILE_ENV=COMPOSER=composer.$(PROFILE).json COMPOSER_VENDOR_DIR=$(VENDOR_DIR)
TESTS=$$($(PRE_PHP) tools/profile.php $(PROFILE) --tests)
PHPCS_CONFIG=var/tools/PHP_CodeSniffer/phpcs.$(PROFILE).xml
PHPCS_PREPARE=sed -e 's\#\./\.\./vendor/\#$(CURDIR)/$(VENDOR_DIR)/\#g' -e 's\#\./\.\.\#$(CURDIR)\#g' tools/phpcs.xml > $(PHPCS_CONFIG)
endif

ifneq ($(filter latte2% php74,$(PROFILE)),)
PHPSTAN_CONFIG=tools/phpstan.latte2.neon
PHPSTAN_BASELINE_CONFIG=tools/phpstan.latte2.baseline.neon
else
PHPSTAN_CONFIG=tools/phpstan.neon
PHPSTAN_BASELINE_CONFIG=tools/phpstan.baseline.neon
endif
# tools/tally/compare.php runs on the primary vendor only (make bench-compare), which a profile does not install.
# tools/tally/native.php is left out: FFI's values have no types.
PHPSTAN_PATHS=src tests tools/corpus tools/tally/tally.php tools/tally/accept.php $(if $(PROFILE),,tools/tally/compare.php) $(SMOKE_PATHS)

## Install

update: ## Update all dependencies
	make update-php
	make update-tally

update-php: ## Update PHP dependencies to the newest set composer.json allows
	$(PRE_PHP) "$(shell command -v composer)" update --no-interaction --no-progress --prefer-dist $(ARGS)

update-trace: ## Update orisai/phpstan-trace to the commit Packagist serves for 1.x-dev, in vendor and in each installed profile
	make update-php ARGS="orisai/phpstan-trace"
	for profile in $(basename $(notdir $(wildcard tools/profiles/*.json))); do \
		case $$profile in php74|lowest) php=php7.4;; php-next) php=php8.5;; default-8.3) php=php8.3;; *) php=php8.4;; esac; \
		if [ -d "vendor-$$profile" ]; then make profile PROFILE=$$profile PRE_PHP="$$php" ARGS="orisai/phpstan-trace" || exit 1; fi; \
	done

update-tally: ## Update Tally in its own Composer project, tools/tally (benchmarks and static analysis need it)
	$(PRE_PHP) "$(shell command -v composer)" update --working-dir=tools/tally --no-interaction --no-progress --prefer-dist $(ARGS)

profile: ## Install a dependency profile into vendor-<name>: make profile PROFILE=latte2 PRE_PHP="php8.4"
	test -n "$(PROFILE)" || { echo "PROFILE is required, one of: $(basename $(notdir $(wildcard tools/profiles/*.json)))"; exit 1; }
	$(PRE_PHP) tools/profile.php $(PROFILE)
	$(PROFILE_ENV) $(PRE_PHP) "$(shell command -v composer)" update --no-interaction --no-progress --prefer-dist $$($(PRE_PHP) tools/profile.php $(PROFILE) --flags) $(ARGS)

## QA

cs: ## Check PHP files coding style
	mkdir -p var/tools/PHP_CodeSniffer
	$(PHPCS_PREPARE)
	$(PROFILE_ENV) $(PRE_PHP) "$(VENDOR_DIR)/bin/phpcs" src tests tools/corpus tools/tally/tally.php tools/tally/accept.php tools/tally/compare.php tools/tally/native.php $(SMOKE_PATHS) --standard=$(PHPCS_CONFIG) --parallel=$(LOGICAL_CORES) $(ARGS)

csf: ## Fix PHP files coding style
	mkdir -p var/tools/PHP_CodeSniffer
	$(PHPCS_PREPARE)
	$(PROFILE_ENV) $(PRE_PHP) "$(VENDOR_DIR)/bin/phpcbf" src tests tools/corpus tools/tally/tally.php tools/tally/accept.php tools/tally/compare.php tools/tally/native.php $(SMOKE_PATHS) --standard=$(PHPCS_CONFIG) --parallel=$(LOGICAL_CORES) $(ARGS)

lint: ## Check src parses on PHP 7.4, the oldest supported version (the Latte 3 adapter needs PHP 8): make lint LINT_PHP=php7.4
	find src -name '*.php' -not -path 'src/Latte/Version/Latte3/*' -print0 | xargs -0 -n1 -P$(LOGICAL_CORES) $(LINT_PHP) -d display_errors=stderr -l > /dev/null

phpstan: ## Analyse code with PHPStan
	test "$(PROFILE)" != lowest || { echo "The lowest profile has no static analysis; use PROFILE=latte2."; exit 1; }
	mkdir -p var/tools
	$(PROFILE_ENV) $(PRE_PHP) "$(VENDOR_DIR)/bin/phpstan" analyse $(PHPSTAN_PATHS) -c $(PHPSTAN_CONFIG) $(ARGS)

phpstan-baseline: ## Add PHPStan errors to baseline
	make phpstan ARGS="-b $(PHPSTAN_BASELINE_CONFIG)"

## Tests

.PHONY: tests
tests: ## Run all tests, with a version profile the suite it names: make tests [PROFILE=<name>] [ARGS=<path>|ARGS=--testsuite=all]
	mkdir -p var/tools/PHPUnit var/tests
	$(PROFILE_ENV) $(PRE_PHP) tools/tests/run.php "$(VENDOR_DIR)/phpstan/phpstan/phpstan.phar" env $(PRE_PHP) $(PHPUNIT_COMMAND) --no-test-tokens $(TESTS) $(ARGS)

tests-releases: ## Check that no installed dependency is newer than the newest release checked in docs/internals/supported-versions.md: make tests-releases [PROFILE=<name>]
	make tests ARGS="tests/Releases $(ARGS)"

tests-tooling: ## Run the tests of the tooling in tools/: make gates, the test runner and the text check
	tools/gates/tests.sh
	php tools/tests/tests.php
	php tools/text/tests/run.php

shellcheck: ## Check the shell scripts in tools/
	shellcheck --severity=warning tools/gates/*.sh

## Coverage

coverage: ## Run all tests with pcov, the PHPStan processes they spawn included, into var/coverage/executed-<id>.json: make coverage [PROFILE=…] [COVERAGE_ID=…]
	rm -rf $(COVERAGE_DIR)/ini $(COVERAGE_DIR)/parts
	mkdir -p $(COVERAGE_DIR)/ini $(COVERAGE_DIR)/parts var/tools/PHPUnit var/tests
	$(PRE_PHP) tools/coverage/ini.php $(COVERAGE_DIR)/ini/coverage.ini
	$(PROFILE_ENV) COVERAGE_INI_DIR="$(CURDIR)/$(COVERAGE_DIR)/ini" COVERAGE_PARTS_DIR="$(CURDIR)/$(COVERAGE_DIR)/parts" $(PRE_PHP) tools/tests/run.php "$(VENDOR_DIR)/phpstan/phpstan/phpstan.phar" env $(PRE_PHP) $(PHPUNIT_COMMAND) --no-test-tokens --testsuite=all $(ARGS)
	$(PRE_PHP) tools/coverage/collect.php $(COVERAGE_DIR)/parts $(COVERAGE_ID) $(COVERAGE_DIR)/executed-$(COVERAGE_ID).json
	rm -rf $(COVERAGE_DIR)/parts

coverage-check: ## Run make coverage on every profile of tools/coverage/config.json (make profile of each first, pcov on its PHP), then make coverage-gaps: make coverage-check [COVERAGE_RUN=0] [BASE=<rev>]
	test "$(COVERAGE_RUN)" = 0 || for profile in $(COVERAGE_PROFILES); do \
		case $$profile in \
			default) make coverage || exit 1;; \
			default-*) make coverage PROFILE=$$profile PRE_PHP="$(PRE_PHP) php$${profile#default-}" || exit 1;; \
			php74) make coverage PROFILE=$$profile PRE_PHP="$(PRE_PHP) php7.4" || exit 1;; \
			*) make coverage PROFILE=$$profile || exit 1;; \
		esac; \
	done
	make coverage-gaps

coverage-gaps: ## Check every uncovered gap of the merged COVERAGE_RUNS (default every profile's) is in the backlog tools/coverage/gaps.json, the backlog held to its version on BASE (default the merge base with origin/v1.x): [COVERAGE_SUMMARY=<markdown file>]
	git show "$(COVERAGE_BASE):tools/coverage/gaps.json" > $(COVERAGE_DIR)/gaps.base.json 2> /dev/null || rm -f $(COVERAGE_DIR)/gaps.base.json
	$(PRE_PHP) tools/coverage/check.php check vendor --base=$(COVERAGE_DIR)/gaps.base.json $(if $(COVERAGE_SUMMARY),--summary=$(COVERAGE_SUMMARY)) $(COVERAGE_RUNS)

coverage-shrink: ## Check tools/coverage/gaps.json only shrinks against BASE (default the merge base with origin/v1.x), without coverage data
	git rev-parse -q --verify "$(COVERAGE_BASE)^{commit}" > /dev/null || { echo "No base revision \"$(COVERAGE_BASE)\" to hold the backlog to."; exit 1; }
	mkdir -p $(COVERAGE_DIR)
	git show "$(COVERAGE_BASE):tools/coverage/gaps.json" > $(COVERAGE_DIR)/gaps.base.json 2> /dev/null || rm -f $(COVERAGE_DIR)/gaps.base.json
	$(PRE_PHP) tools/coverage/check.php shrink --base=$(COVERAGE_DIR)/gaps.base.json

coverage-report: ## Print the coverage of COVERAGE_RUNS per namespace, write the gaps with their classes to var/coverage/gaps.json, clover.xml and html/: [DEPENDENTS=<executed.json>,…]
	$(PRE_PHP) tools/coverage/check.php report vendor --report=$(COVERAGE_DIR)/gaps.json --clover=$(COVERAGE_DIR)/clover.xml --html=$(COVERAGE_DIR)/html $(if $(DEPENDENTS),--dependents=$(DEPENDENTS)) $(COVERAGE_RUNS)

coverage-baseline: ## Rewrite tools/coverage/gaps.json to the gaps of COVERAGE_RUNS: classifications kept, new gaps unclassified, stale entries dropped
	$(PRE_PHP) tools/coverage/check.php baseline vendor $(COVERAGE_RUNS)

tests-coverage-tool: ## Run the tests of tools/coverage
	$(PRE_PHP) tools/coverage/tests/run.php vendor

## Text

text: ## Check comments and docs against the text rules, the baseline tools/text/baseline.json held to its version on BASE (default the merge base with origin/v1.x): make text [BASE=<rev>] [TEXT_PRIVATE_WORDS=<file>]
	mkdir -p var/text
	git show "$(COVERAGE_BASE):tools/text/baseline.json" > var/text/baseline.base.json 2> /dev/null || rm -f var/text/baseline.base.json
	$(PRE_PHP) tools/text/check.php --base=var/text/baseline.base.json

text-baseline: ## Rewrite tools/text/baseline.json to the current violations
	$(PRE_PHP) tools/text/check.php --baseline

## Gates

gates: ## Run every gate (or the set SET=<name>) on the committed HEAD and record the results in var/gates/<tree>: make gates [SET=local] [ALLOW_DIRTY=1] [REUSE=0] [ONLY_MISSING=1]
	GATES_SET=$(SET) ALLOW_DIRTY=$(ALLOW_DIRTY) REUSE=$(REUSE) ONLY_MISSING=$(ONLY_MISSING) tools/gates/gates.sh run

gates-missing: ## Run only the gates (of the set SET=<name>) the record of HEAD lacks, failed or stale and record them
	GATES_SET=$(SET) ALLOW_DIRTY=$(ALLOW_DIRTY) REUSE=$(REUSE) ONLY_MISSING=1 tools/gates/gates.sh run

gates-check: ## Check the record of HEAD (or REV=<rev>) is complete and green, for every gate or the set SET=<name>: make gates-check [REV=<rev>] [SET=local]
	GATES_SET=$(SET) tools/gates/gates.sh check $(REV)

## Benchmarks

bench: ## Count the benchmarks' instructions with Tally on the primary vendor, PHP 8.4: make bench [BENCH_OUT=var/tally/<name>] [ARGS="--filter=AnalysisBench"]
	rm -rf $(BENCH_OUT)
	$(PRE_PHP) $(TALLY) run --config=$(TALLY_CONFIG) --output=$(BENCH_OUT) $(ARGS)

bench-compare: ## Compare two runs of make bench case by case: make bench-compare BASE=var/tally/before HEAD=var/tally/after [ARGS=--markdown]
	$(PRE_PHP) tools/tally/compare.php $(ARGS) $(BASE) $(HEAD)

bench-native: ## Compare checkouts or commits by the processor's own instruction counter, in seconds: make bench-native BASE=v1.x [HEAD=". <another>"] [ARGS="--filter=F1 --runs=2 --jobs=8"]
	$(PRE_PHP) tools/tally/native.php $(ARGS) $(BASE) $(or $(HEAD),.)

bench-accept: ## Write the counts of every case of a run into the benchmarks' expectations, from CI only: make bench-accept RESULTS=<downloaded artifact>
	$(PRE_PHP) $(TALLY) accept --config=$(TALLY_ACCEPT_CONFIG) $(RESULTS)

tests-tally: ## Run the tests of make bench-compare and make bench-accept
	$(PRE_PHP) tools/tally/tests.php $(TALLY)

## Corpus

# Refreshing a profile's corpus = make profile (floating) + make corpus-harvest + make corpus-manifest, in ONE commit.
corpus-install: ## Install the versions tests/Corpus/manifest.<profile>.json records (CI)
	$(if $(PROFILE),$(PRE_PHP) tools/profile.php $(PROFILE))
	$(PRE_PHP) tools/corpus/manifest-composer.php $(or $(PROFILE),default)
	COMPOSER=composer.corpus-$(or $(PROFILE),default).json COMPOSER_VENDOR_DIR=$(VENDOR_DIR) $(PRE_PHP) "$(shell command -v composer)" update --no-interaction --no-progress --prefer-dist $(if $(PROFILE),$$($(PRE_PHP) tools/profile.php $(PROFILE) --flags)) $(ARGS)

corpus-harvest: ## Harvest upstream Latte test templates of the installed versions into var/corpus/templates/<profile>
	$(PROFILE_ENV) $(PRE_PHP) tools/corpus/harvest.php $(or $(PROFILE),default)

corpus-manifest: ## Rewrite tests/Corpus/manifest.<profile>.json from a corpus analysis and print the state diff
	CORPUS_MANIFEST_WRITE=1 $(PROFILE_ENV) $(PRE_PHP) "$(VENDOR_DIR)/bin/phpunit" -c $(PHPUNIT_CONFIG) tests/Corpus $(ARGS)

smoke-app: ## Local only: analyse the Latte 3 application in APP=<dir> (required; ENGINE=<file> for its engine loader) with its own PHPStan, fail on internal errors
	$(PRE_PHP) tools/smoke/app.php "$(or $(APP),$(error APP=<dir> is required))" $(ENGINE)

## Utilities

.SILENT: $(shell grep -h -E '^[a-zA-Z_-]+:.*?$$' $(MAKEFILE_LIST) | sort -u | awk 'BEGIN {FS = ":.*?"}; {printf "%s ", $$1}')

list:
	awk 'BEGIN {FS = ":.*##"; printf "Usage:\n  make \033[36m<target>\033[0m\n"}'
	@max_len=0; \
	for target in $$(grep -h -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "} {print $$1}'); do \
		len=$${#target}; \
		if [ $$len -gt $$max_len ]; then \
			max_len=$$len; \
		fi \
	done; \
	awk -v max_len=$$max_len 'BEGIN {FS = ":.*?## "; last_section=""} \
	/^## /{last_section=sprintf("\n\033[1m%s\033[0m", substr($$0, 4)); next} \
	/^[a-zA-Z_-]+:.*?## /{if (last_section != "") { printf "%s\n", last_section; last_section=""; } printf "  \033[36m%-*s\033[0m %s\n", max_len + 1, $$1, $$2}' $(MAKEFILE_LIST)

PRE_PHP=XDEBUG_MODE=off

PHPUNIT_COMMAND="$(VENDOR_DIR)/bin/paratest" -c $(PHPUNIT_CONFIG) --runner=WrapperRunner -p$(LOGICAL_CORES)
COVERAGE_DIR=var/coverage
COVERAGE_ID ?= $(or $(PROFILE),default)
COVERAGE_PROFILES=$(shell php -r 'echo implode(" ", json_decode(file_get_contents("tools/coverage/config.json"), true)["profiles"]);')
COVERAGE_RUNS ?= $(foreach profile,$(COVERAGE_PROFILES),$(COVERAGE_DIR)/executed-$(profile).json)
COVERAGE_BASE=$(or $(filter-out 0000000000000000000000000000000000000000,$(BASE)),$(shell git merge-base HEAD origin/v1.x 2> /dev/null))

LOGICAL_CORES=$(shell nproc || sysctl -n hw.logicalcpu || wmic cpu get NumberOfLogicalProcessors || echo 4)
