# shellcheck shell=bash disable=SC2034
# The gates of make gates, in the order they run; sourced by tools/gates/gates.sh.

keep=20
tmpdir=var/tmp/gates
clean=(var/tools var/tmp var/tests/containers)
siblings=()

make='env -u CLAUDECODE -u AI_AGENT make LOGICAL_CORES=16'
php84="'PRE_PHP=XDEBUG_MODE=off php8.4'"
php74="'PRE_PHP=XDEBUG_MODE=off php7.4'"
code='src extension.neon tools/installed.php config stubs patches composer.json Makefile'
analysed='tests tools/corpus tools/tally/tally.php tools/tally/compare.php tools/smoke/app.php tools/smoke/app-bootstrap.php'

gate tooling 'make tests-tooling'
sets local
inputs tools/gates tools/tests tools/text Makefile

gate shellcheck 'make shellcheck'
sets local
inputs tools/gates Makefile
tool 'shellcheck --version | sed -n 2p'

gate cs "$make $php84 cs"
sets local
inputs src $analysed tools/phpcs.xml composer.json Makefile
untracked composer.lock
tool 'php8.4 -v'

gate lint "$make lint"
sets local
inputs src Makefile
tool 'php7.4 -v'

gate lint-8.5 "$make lint LINT_PHP=php8.5"
sets local
inputs src Makefile
tool 'php8.5 -v'

for profile in default latte2 latte2-nette32 latte30; do
	if [ "$profile" = default ]; then
		name=phpstan
		vendor=vendor
		gate "$name" "$make $php84 phpstan"
		sets local
		untracked composer.lock
	else
		name="phpstan-$profile"
		vendor="vendor-$profile"
		gate "$name" "$make $php84 PROFILE=$profile phpstan"
		inputs "tools/profiles/$profile.json" tools/profile.php
		untracked "composer.$profile.json" "composer.$profile.lock"
	fi
	if [ "$profile" = latte2 ] || [ "$profile" = latte2-nette32 ]; then
		inputs tools/phpstan.latte2.neon tools/phpstan.latte2.baseline.neon
	else
		inputs tools/phpstan.neon tools/phpstan.baseline.neon
	fi
	inputs $code $analysed tools/phpstan.common.neon tools/phpstan.cache.php tools/tally/composer.json
	untracked tools/tally/composer.lock
	tool 'php8.4 -v'
	tool "cd $vendor && php8.4 phpstan/phpstan/phpstan.phar --version"
	tool "php tools/installed.php $vendor orisai/phpstan-trace"
done

for profile in default latte2 latte2-nette32 latte30 latte31-lowest php74 lowest php-next; do
	php=php8.4
	pre=$php84
	if [ "$profile" = php74 ] || [ "$profile" = lowest ]; then
		php=php7.4
		pre=$php74
	elif [ "$profile" = php-next ]; then
		php=php8.5
		pre="'PRE_PHP=XDEBUG_MODE=off php8.5'"
	fi
	if [ "$profile" = default ]; then
		vendor=vendor
		gate tests "$make $pre tests"
		sets local
		untracked composer.lock
	else
		vendor="vendor-$profile"
		gate "tests-$profile" "$make $pre PROFILE=$profile tests"
		[ "$profile" != lowest ] || sets local
		inputs "tools/profiles/$profile.json"
		untracked "composer.$profile.json" "composer.$profile.lock"
	fi
	inputs $code tests tools/corpus tools/phpunit.xml tools/profile.php docs/README.md docs/internals/supported-versions.md
	untracked "var/corpus/templates/$profile/manifest-source.json"
	tool "$php -v"
	tool "cd $vendor && $php phpstan/phpstan/phpstan.phar --version"
	tool "php tools/installed.php $vendor orisai/phpstan-trace"
done
