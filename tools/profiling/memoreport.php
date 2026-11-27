<?php declare(strict_types = 1);

// usage: php memoreport.php <tpc json> <sampler json> [top=30]
$tp = json_decode(file_get_contents($argv[1]), true);
$smp = json_decode(file_get_contents($argv[2]), true);
$top = (int) ($argv[3] ?? 30);
$sets = $tp['sets'];

echo "== memoisation keys per domain: distinct / entries (hit rate a per-process memo with that key would get)\n";
echo "k0 body only; k1 + entry class + foreign; k2 + bound locals; k3 + all locals/heap of the activation, path vars, domain state; k4 = k3 without path vars;\n";
echo "perState: one entering path, its activation's locals+heap and its domain state (no path vars); perStateVars: with path vars\n";
printf("%-8s %9s %9s %9s %9s %9s %9s %11s %11s\n", 'domain', 'entries', 'k0', 'k1', 'k2', 'k3', 'k4', 'perState', 'perStVars');
foreach (['tree', 'forms', 'latte', 'attach', 'all'] as $d) {
	$k0 = $sets["memo:k0:$d"] ?? null;
	if ($k0 === null) {
		continue;
	}

	$row = [$k0['total']];
	foreach (['k0', 'k1', 'k2', 'k3', 'k4novars'] as $k) {
		$key = $d === 'all' && in_array($k, ['k1', 'k3'], true) ? "memo:{$k}x:all" : "memo:$k:$d";
		$row[] = isset($sets[$key]) ? $sets[$key]['distinct'] : null;
	}

	$ps = $sets["memo:perState:$d"] ?? null;
	$pv = $sets["memo:perStateVars:$d"] ?? null;
	$cells = array_map(fn ($v) => $v ?? '-', $row);
	$cells[] = $ps ? $ps['distinct'] . '/' . $ps['total'] : '-';
	$cells[] = $pv ? $pv['distinct'] . '/' . $pv['total'] : '-';
	printf("%-8s %9d %9s %9s %9s %9s %9s %11s %11s\n", $d, ...$cells);
}

echo "\n(hit rate = 1 - distinct/entries)\n";
foreach (['tree', 'forms', 'latte', 'all'] as $d) {
	$t = $sets["memo:k0:$d"]['total'] ?? 0;
	if ($t === 0) {
		continue;
	}

	$line = [];
	foreach (['k0', 'k1', 'k2', 'k3', 'k4novars'] as $k) {
		$key = $d === 'all' && in_array($k, ['k1', 'k3'], true) ? "memo:{$k}x:all" : "memo:$k:$d";
		if (isset($sets[$key])) {
			$line[] = sprintf('%s %.0f%%', $k, 100 * (1 - $sets[$key]['distinct'] / $t));
		}
	}

	foreach (['perState', 'perStateVars'] as $k) {
		$s = $sets["memo:$k:$d"] ?? null;
		if ($s !== null) {
			$line[] = sprintf('%s %.0f%%', $k, 100 * (1 - $s['distinct'] / $s['total']));
		}
	}

	echo "$d: " . implode(', ', $line) . "\n";
}

echo "\n== trace subjects\n";
foreach ($sets as $k => $v) {
	if (strncmp($k, 'traceSubjects', 13) === 0 || strncmp($k, 'tree.', 5) === 0 || $k === 'summaryBuilds') {
		printf("%-28s distinct %6d of %7d\n", $k, $v['distinct'], $v['total']);
	}
}

// top bodies by entries x exclusive samples
$entries = [];
foreach ($tp['bodies'] as $key => $e) {
	$entries[$key] = $e;
}

$samples = [];
foreach ($smp['bodies'] as $k => $c) {
	[$dom, $body] = explode(' ', $k, 2) + [1 => ''];
	$body = str_replace('/composer/../', '/', $body);
	$samples[$body] = ($samples[$body] ?? 0) + $c;
}

$norm = static fn (string $s): string => preg_replace('#^.*/(gen-[a-z]+|lib[a-z-]*)/#', '', $s);
$rows = [];
foreach ($entries as $key => [$n, $states, $incl, $excl, $_, $pkg]) {
	$s = 0;
	foreach ($samples as $body => $c) {
		if ($norm($body) === $norm($key)) {
			$s += $c;
		}
	}

	$rows[$norm($key)] = [$n, $states, $s, $pkg];
}

uasort($rows, fn ($a, $b) => $b[2] <=> $a[2]);
$sec = $smp['interval_us'] / 1e6;
echo "\n== top $top bodies by exclusive sampled time (first run): entries, entering paths, s, s per 1000 entries\n";
foreach (array_slice($rows, 0, $top, true) as $k => [$n, $states, $s, $pkg]) {
	printf("%7d %7d %6.2f s %6.2f  %s\n", $n, $states, $s * $sec, $n ? 1000 * $s * $sec / $n : 0, $k);
}

$tot = ['first-party' => [0, 0, 0], 'vendor' => [0, 0, 0]];
foreach ($rows as [$n, $states, $s, $pkg]) {
	$g = $pkg === 'first-party' ? 'first-party' : 'vendor';
	$tot[$g][0] += $n;
	$tot[$g][1] += $states;
	$tot[$g][2] += $s;
}

echo "\n== entries / paths / sampled exclusive s by origin\n";
foreach ($tot as $g => [$n, $states, $s]) {
	printf("%-12s entries %7d paths %7d  %6.1f s\n", $g, $n, $states, $s * $sec);
}

$dom = [];
foreach ($tp['domainBodies'] as $d => $keys) {
	$dom[$d] = array_flip($keys);
}

echo "\n== cross-domain: bodies entered by more than one domain\n";
$multi = [];
foreach ($dom as $d => $keys) {
	foreach ($keys as $k => $_) {
		$multi[$k][$d] = true;
	}
}

$combo = [];
foreach ($multi as $k => $ds) {
	ksort($ds);
	$c = implode('+', array_keys($ds));
	$combo[$c][0] = ($combo[$c][0] ?? 0) + 1;
	$combo[$c][1] = ($combo[$c][1] ?? 0) + ($entries[$k][0] ?? 0);
}

uasort($combo, fn ($a, $b) => $b[1] <=> $a[1]);
foreach ($combo as $c => [$bodies, $n]) {
	printf("%-24s bodies %6d, entries (all domains) %7d\n", $c, $bodies, $n);
}
