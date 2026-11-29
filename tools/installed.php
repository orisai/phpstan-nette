<?php declare(strict_types = 1);

// Usage: tools/installed.php <vendor-dir> <package>
// Prints the installed version and commit of the package, an input of the gates (tools/gates/config.sh).

$vendorDirectory = $argv[1] ?? '';
$package = $argv[2] ?? '';

$content = @file_get_contents($vendorDirectory . '/composer/installed.json');
$installed = $content === false ? null : json_decode($content, true);
foreach (is_array($installed) ? $installed['packages'] ?? [] : [] as $entry) {
	if (($entry['name'] ?? null) === $package) {
		echo $entry['version'] ?? '', ' ', $entry['source']['reference'] ?? $entry['dist']['reference'] ?? '', "\n";
		exit(0);
	}
}

echo sprintf("%s is not installed in %s\n", $package, $vendorDirectory);
exit(1);
