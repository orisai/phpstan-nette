<?php declare(strict_types = 1);

// usage: php tpreport.php <tp json> [top=30]
$d = json_decode(file_get_contents($argv[1]), true);
$top = (int) ($argv[2] ?? 30);
$wall = $d['wall_ns'] / 1e9;
$cpu = $d['cpu']['ru_utime.tv_sec'] + $d['cpu']['ru_utime.tv_usec'] / 1e6 + $d['cpu']['ru_stime.tv_sec'] + $d['cpu']['ru_stime.tv_usec'] / 1e6;
printf("wall %.1f s, cpu %.1f s, peak %d MB\n", $wall, $cpu, $d['peak'] / 1048576);

$regions = [];
$regionIncl = [];
foreach ($d['labels'] as $label => [$calls, $incl, $excl]) {
	$r = explode('|', $label)[0];
	$regions[$r]['excl'] = ($regions[$r]['excl'] ?? 0) + $excl;
	$regions[$r]['calls'] = ($regions[$r]['calls'] ?? 0) + $calls;
}

$covered = array_sum(array_column($regions, 'excl'));
uasort($regions, fn ($a, $b) => $b['excl'] <=> $a['excl']);
echo "\n== regions, exclusive (innermost) time; outside any region = PHPStan itself and unlabelled code\n";
printf("%-28s %9s %6s %12s\n", 'region', 's', '%wall', 'calls');
foreach ($regions as $r => $v) {
	printf("%-28s %9.2f %5.1f%% %12d\n", $r, $v['excl'] / 1e9, 100 * $v['excl'] / $d['wall_ns'], $v['calls']);
}

printf("%-28s %9.2f %5.1f%%\n", '(outside regions)', ($d['wall_ns'] - $covered) / 1e9, 100 * ($d['wall_ns'] - $covered) / $d['wall_ns']);

echo "\n== top labels by inclusive time (non-recursive)\n";
$labels = $d['labels'];
uasort($labels, fn ($a, $b) => $b[1] <=> $a[1]);
foreach (array_slice($labels, 0, $top, true) as $label => [$calls, $incl, $excl]) {
	printf("%9.2f s incl %9.2f s excl %10d  %s\n", $incl / 1e9, $excl / 1e9, $calls, $label);
}

echo "\n== top labels by exclusive time\n";
uasort($labels, fn ($a, $b) => $b[2] <=> $a[2]);
foreach (array_slice($labels, 0, $top, true) as $label => [$calls, $incl, $excl]) {
	printf("%9.2f s excl %9.2f s incl %10d  %s\n", $excl / 1e9, $incl / 1e9, $calls, $label);
}

echo "\n== counts\n";
ksort($d['counts']);
foreach ($d['counts'] as $k => $v) {
	if (strncmp($k, 'tracesBy:', 9) === 0) {
		continue;
	}

	printf("%10d  %s\n", $v, $k);
}

echo "\n== traces by creator\n";
foreach ($d['counts'] as $k => $v) {
	if (strncmp($k, 'tracesBy:', 9) === 0) {
		printf("%10d  %s\n", $v, substr($k, 9));
	}
}

echo "\n== sets (distinct / total)\n";
ksort($d['sets']);
foreach ($d['sets'] as $k => $v) {
	printf("%10d / %10d  %5.1f%%  %s\n", $v['distinct'], $v['total'], $v['total'] ? 100 * $v['distinct'] / $v['total'] : 0, $k);
}

// bodies
$bodies = $d['bodies'];
$byPkg = [];
$totEntries = 0;
$totExcl = 0;
foreach ($bodies as $key => [$entries, $states, $incl, $excl, $_, $pkg]) {
	$byPkg[$pkg]['entries'] = ($byPkg[$pkg]['entries'] ?? 0) + $entries;
	$byPkg[$pkg]['excl'] = ($byPkg[$pkg]['excl'] ?? 0) + $excl;
	$byPkg[$pkg]['bodies'] = ($byPkg[$pkg]['bodies'] ?? 0) + 1;
	$totEntries += $entries;
	$totExcl += $excl;
}

uasort($byPkg, fn ($a, $b) => $b['excl'] <=> $a['excl']);
printf("\n== bodies: %d distinct, %d entries, %.2f s exclusive in bodies\n", count($bodies), $totEntries, $totExcl / 1e9);
foreach ($byPkg as $pkg => $v) {
	printf("%-32s bodies %6d entries %9d excl %8.2f s %5.1f%%\n", $pkg, $v['bodies'], $v['entries'], $v['excl'] / 1e9, 100 * $v['excl'] / max(1, $totExcl));
}

$sorted = $bodies;
uasort($sorted, fn ($a, $b) => $b[3] <=> $a[3]);
echo "\n== top bodies by exclusive time (entries, states, incl s, excl s)\n";
foreach (array_slice($sorted, 0, $top, true) as $key => [$entries, $states, $incl, $excl, $_, $pkg]) {
	printf("%8d %8d %8.2f %8.2f  %s\n", $entries, $states, $incl / 1e9, $excl / 1e9, preg_replace('#^.*/(app|scripts|vendor)/#', '$1/', $key));
}

uasort($sorted, fn ($a, $b) => $b[0] <=> $a[0]);
echo "\n== top bodies by entries\n";
foreach (array_slice($sorted, 0, $top, true) as $key => [$entries, $states, $incl, $excl, $_, $pkg]) {
	printf("%8d %8d %8.2f %8.2f  %s\n", $entries, $states, $incl / 1e9, $excl / 1e9, preg_replace('#^.*/(app|scripts|vendor)/#', '$1/', $key));
}

echo "\n== domain overlap (distinct bodies entered by each pair)\n";
$db = [];
foreach ($d['domainBodies'] as $dom => $keys) {
	$db[$dom] = array_flip($keys);
	printf("%-10s %6d bodies\n", $dom, count($keys));
}

$doms = array_keys($db);
foreach ($doms as $i => $a) {
	foreach ($doms as $j => $b) {
		if ($j <= $i) {
			continue;
		}

		$both = count(array_intersect_key($db[$a], $db[$b]));
		$fp = 0;
		foreach (array_intersect_key($db[$a], $db[$b]) as $k => $_) {
			$fp += strpos($k, '/vendor/') === false ? 1 : 0;
		}

		printf("%-10s & %-10s %6d bodies (%d first-party)\n", $a, $b, $both, $fp);
	}
}

foreach ($d['setsTop'] as $name => $items) {
	echo "\n== $name (top)\n";
	foreach (array_slice($items, 0, $top, true) as $k => $v) {
		printf("%8d  %s\n", $v, $k);
	}
}
