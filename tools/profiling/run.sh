#!/bin/bash
# usage: run.sh <app dir> <out prefix> <mode: plain|tp|tpc|spx> [extra phpstan args...]
# Runs phpstan analyse --debug in one process without PHPStan's restart, with the restart's opcache and turbo settings.
APP=$1; OUT=$2; MODE=$3; shift 3
V=$APP/vendor/phpstan/phpstan
TURBO=$V/turbo-ext/linux-gnu-x86_64/phpstan_turbo-8.4.so
INI=(-d memory_limit=-1 -d zend.assertions=-1 -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.jit=disable
	-d opcache.jit_buffer_size=0 -d opcache.validate_timestamps=0 -d opcache.file_update_protection=0 -d opcache.max_file_size=0
	-d opcache.save_comments=1 -d opcache.optimization_level=0x7FFEBFFF -d opcache.memory_consumption=256
	-d opcache.interned_strings_buffer=64 -d opcache.max_accelerated_files=20000 -d pcov.enabled=0
	-d extension=$TURBO -d phpstan_turbo.extension_path=$TURBO)
EXTRA=()
ENV=(PHPSTAN_RESTART=manual VARIANT=${VARIANT:-plain})
case $MODE in
	plain) ;;
	tp) ENV+=(TP=1 TP_OUT=$OUT.tp) ;;
	tpc) ENV+=(TP=1 TPC=1 TP_OUT=$OUT.tp) ;;
	sample) ENV+=(TP=1 TP_OUT=$OUT.tp SAMPLER_OUT=$OUT.smp SAMPLER_US=${SAMPLER_US:-2000}); EXTRA=(--autoload-file=$(dirname $0)/sampler.php) ;;
	spx) INI+=(-d extension=spx.so); ENV+=(SPX_ENABLED=1 SPX_REPORT=flat SPX_METRICS=wt,zm SPX_FP_LIVE=0 SPX_FP_LIMIT=400 SPX_FP_INC=${SPX_FP_INC:-1}) ;;
esac
ulimit -s 262144
cd "$APP" || exit 1
echo "load before: $(cut -d' ' -f1-3 /proc/loadavg)" > $OUT.meta
START=$(date +%s.%N)
env "${ENV[@]}" /usr/bin/time -v php8.4 "${INI[@]}" $V/phpstan.phar analyse -c ${CONFIG:-phpstan.neon} ${DEBUG---debug} --no-progress --error-format=raw "${EXTRA[@]}" "$@" > $OUT.out 2> $OUT.err
RC=$?
END=$(date +%s.%N)
echo "rc=$RC wall=$(php8.4 -r "echo $END - $START;")" >> $OUT.meta
echo "load after: $(cut -d' ' -f1-3 /proc/loadavg)" >> $OUT.meta
grep -E 'User time|System time|Maximum resident|Elapsed' $OUT.err >> $OUT.meta
cat $OUT.meta
