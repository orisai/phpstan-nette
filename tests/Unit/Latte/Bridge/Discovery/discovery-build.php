<?php declare(strict_types = 1);

// Runs Latte's discovery build of a config in a process of its own and prints, as JSON, the
// files the renderers it linked read: argv[1] the config, argv[2] its tmpDir, argv[3] the analysed path.

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Discovery\PreAnalysisIndexBuilder;
use OriPhpstan\Nette\Support\PhpstanRuntimeStubs;
use PHPStan\DependencyInjection\ContainerFactory;

require __DIR__ . '/../../../../autoload.php';

[, $config, $tmpDir, $path] = $argv;
$root = (string) realpath(__DIR__ . '/../../../../..');
$factory = new ContainerFactory($root);
$container = $factory->create(
	$tmpDir,
	[$factory->getConfigDirectory() . '/config.level8.neon', $config],
	[$path],
	[$root],
	[$path],
	'8',
);

PhpstanRuntimeStubs::ensureLoaded();
$builder = $container->getService('latteDiscoveryPreAnalysisIndexBuilder');
assert($builder instanceof PreAnalysisIndexBuilder);
$builder->build();

$store = $container->getService('latteDiscoveryStore');
assert($store instanceof DiscoveryStore);
$source = $container->getService('latteDiscoveryRecordSource');
assert($source instanceof DiscoveryRecordSource);

$read = [];
foreach ($store->linkedClasses() as $renderer) {
	foreach ($source->factsFor($renderer)->getReadSet() as $file) {
		$read[(string) realpath($file)] = true;
	}
}

echo json_encode(['linked' => count($store->linkedClasses()), 'read' => array_keys($read)]);
