<?php
$dir = $argv[1];
$ans = ['props'=>[], 'n'=>0, 'deps'=>[], 'firstparty'=>[]]; $env = ['n'=>0,'rs'=>[],'factsNull'=>0,'vd'=>[]]; $body=['deps'=>[],'reads'=>[],'sz'=>[]];
$depFiles = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
	$raw = file_get_contents($f->getPathname()); if ($raw==='') continue;
	$x = @unserialize($raw, ['allowed_classes'=>false]); if (!is_array($x)) continue;
	if (isset($x['v']) && is_object($x['v'])) {
		$a = (array)$x['v']; $cn = $a['__PHP_Incomplete_Class_Name'];
		if (!isset($ans['props'][$cn])) { $ans['props'][$cn] = array_map(fn($k)=>preg_replace('/\0.*\0/','',$k), array_keys($a)); }
		$ans['n']++; $ans['deps'][$cn][] = count($x['d']);
		foreach ($x['d'] as $p => $_) { $depFiles[$cn][$p] = ($depFiles[$cn][$p] ?? 0) + 1; }
	}
	if (is_array($x['v'] ?? null) && isset($x['v']['reads'])) { $body['deps'][] = count($x['d']); $body['sz'][] = strlen($raw); $body['reads'][] = array_sum(array_map('count', $x['v']['reads'])); foreach ($x['d'] as $p => $_) { $depFiles['body'][$p] = ($depFiles['body'][$p] ?? 0) + 1; } }
	if (isset($x['formatVersion'], $x['readSetHashes'])) { $env['n']++; $env['rs'][] = count($x['readSetHashes']); if ($x['facts'] === null) $env['factsNull']++; $env['vd'][] = is_array($x['valueDependencies'] ?? null) ? count($x['valueDependencies']) : 0; foreach ($x['readSetHashes'] as $p => $_) { $depFiles['env'][$p] = ($depFiles['env'][$p] ?? 0) + 1; } }
}
function st($a){ if(!$a) return '-'; sort($a); $n=count($a); return sprintf('n=%d sum=%d med=%s p90=%s max=%s', $n, array_sum($a), $a[intdiv($n,2)], $a[(int)($n*0.9)], $a[$n-1]); }
print_r($ans['props']);
foreach ($ans['deps'] as $cn=>$d) echo "$cn deps ", st($d), "\n";
echo "body answers deps ", st($body['deps']), " reads ", st($body['reads']), " bytes ", st($body['sz']), "\n";
echo "envelopes $env[n] factsNull=$env[factsNull] readset ", st($env['rs']), " valueDeps ", st($env['vd']), "\n";
foreach ($depFiles as $k => $m) { arsort($m); $vendor = count(array_filter(array_keys($m), fn($p)=>strpos($p,'/vendor/')!==false)); echo "$k: distinct dep files=", count($m), " vendor=$vendor top:\n"; foreach (array_slice($m,0,6,true) as $p=>$c) echo "   $c  $p\n"; }
