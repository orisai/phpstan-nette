<?php declare(strict_types = 1);

// usage: php smpreport.php <sampler json> [top=30]
$d = json_decode(file_get_contents($argv[1]), true);
$top = (int) ($argv[2] ?? 30);
$n = $d['n'];
$sec = $d['interval_us'] / 1e6;
printf("samples %d (~%.1f s at %d us)\n", $n, $n * $sec, $d['interval_us']);

$agg = static function (callable $key) use ($d): array {
	$out = [];
	foreach ($d['keys'] as $k => $c) {
		[$domain, $leafLib, $leafExt, $trace, $file, $outer, $traceDomain] = explode('|', $k) + [5 => '?', 6 => '?'];
		$kk = $key($domain, $leafLib, $leafExt, $trace, $file, $outer, $traceDomain);
		if ($kk === null) {
			continue;
		}

		$out[$kk] = ($out[$kk] ?? 0) + $c;
	}

	arsort($out);

	return $out;
};
$print = static function (string $title, array $rows, int $limit = 100) use ($n, $sec): void {
	echo "\n== $title\n";
	foreach (array_slice($rows, 0, $limit, true) as $k => $c) {
		printf("%7d %6.1f%% %7.1f s  %s\n", $c, 100 * $c / $n, $c * $sec, $k);
	}
};

$print('by domain (innermost domain marker on the stack; phpstan = no library frame)', $agg(fn ($dom) => $dom));
$print('by OUTERMOST domain marker (who asked first)', $agg(fn ($dom, $l, $e, $t, $f, $o) => $o));
$print('by trace domain (Composer on stack: everything under a trace of that domain, incl. what hooks call)', $agg(fn ($dom, $l, $e, $t, $f, $o, $td) => $t === 'trace' ? $td : null));
$print('outer x inner domain', $agg(fn ($dom, $l, $e, $t, $f, $o) => $o . ' > ' . $dom), 40);
$print('by domain x in-trace', $agg(fn ($dom, $l, $e, $t) => $dom . ' ' . $t), 40);
$print('by leaf category (innermost library frame)', $agg(fn ($dom, $l) => $l), 40);
$print('trace samples: domain x leaf category', $agg(fn ($dom, $l, $e, $t) => $t === 'trace' ? $dom . ' / ' . $l : null), 60);
$print('trace samples: leaf outside the library (what the trace spends in PHPStan/parser/reflection)', $agg(fn ($dom, $l, $e, $t) => $t === 'trace' ? $e : null), 20);
$print('by leaf outside the library (all samples)', $agg(fn ($dom, $l, $e) => $e), 20);
$print('by analysed file kind', $agg(fn ($dom, $l, $e, $t, $f) => $f), 20);
$print('phpstan-only samples by analysed file kind', $agg(fn ($dom, $l, $e, $t, $f) => $dom === 'phpstan' ? $f : null), 20);
$print('latte-compile samples by file kind', $agg(fn ($dom, $l, $e, $t, $f) => $dom === 'latte-compile' ? $f : null), 20);
$print('domain x file kind', $agg(fn ($dom, $l, $e, $t, $f) => $dom . ' @' . $f), 50);

// bodies
$bodies = $d['bodies'];
$traceTotal = array_sum($bodies);
$byDom = [];
$byPkg = [];
foreach ($bodies as $k => $c) {
	[$dom, $rest] = explode(' ', $k, 2) + [1 => ''];
	$byDom[$dom] = ($byDom[$dom] ?? 0) + $c;
	$pkg = 'first-party';
	if (preg_match('#/vendor/([^/]+/[^/]+)/#', $rest, $m) === 1) {
		$pkg = $m[1];
	} elseif ($rest === '(entry program)') {
		$pkg = '(entry program)';
	}

	$byPkg[$dom . ' ' . $pkg] = ($byPkg[$dom . ' ' . $pkg] ?? 0) + $c;
}

arsort($byDom);
arsort($byPkg);
$print('trace samples by trace domain (body stack)', $byDom);
$print('trace samples by domain and package of the running body', $byPkg, 40);
$short = [];
foreach ($bodies as $k => $c) {
	$short[preg_replace('#/tmp/[^ ]*/(gen-[a-z]+|lib-[a-z]+|lib)/#', '', $k)] = $c;
}

$print('top bodies (exclusive samples, domain + body)', $short, $top);

$print('top leaf functions', $d['leafFns'], $top);
$print('top innermost library functions', $d['libFns'], $top);
