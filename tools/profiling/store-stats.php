<?php
// usage: php store-stats.php <dir>
$dir = $argv[1];
$kinds = []; $deps = []; $bytes = []; $empty=0; $n=0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
	if (!$f->isFile()) continue;
	$n++;
	$raw = file_get_contents($f->getPathname());
	$sz = strlen($raw);
	if ($sz === 0) { $empty++; continue; }
	$x = @unserialize($raw, ['allowed_classes' => false]);
	if (!is_array($x)) { $k = 'nonarray:' . (is_object($x) ? get_class($x) : gettype($x)); }
	else {
		$v = $x['v'] ?? null;
		if (is_array($v)) { $kk = array_keys($v); sort($kk); $k = 'v[' . implode(',', array_slice($kk,0,6)) . (count($kk)>6?',…':'') . ']'; }
		elseif (is_object($v)) { $a=(array)$v; $k = "obj:" . ($a["__PHP_Incomplete_Class_Name"] ?? get_class($v)); }
		else { $k = 'top[' . implode(',', array_keys($x)) . ']:' . gettype($v); }
		if (isset($x['d']) && is_array($x['d'])) { $deps[$k][] = count($x['d']); }
	}
	$kinds[$k] = ($kinds[$k] ?? 0) + 1;
	$bytes[$k] = ($bytes[$k] ?? 0) + $sz;
}
arsort($kinds);
echo "files=$n empty=$empty\n";
foreach ($kinds as $k => $c) {
	$d = $deps[$k] ?? []; sort($d);
	printf("%6d %10d B  deps med=%s max=%s  %s\n", $c, $bytes[$k], $d ? $d[intdiv(count($d),2)] : '-', $d ? end($d) : '-', substr($k,0,160));
}
