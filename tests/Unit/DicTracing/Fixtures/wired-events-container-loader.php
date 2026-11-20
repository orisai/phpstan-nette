<?php declare(strict_types = 1);

use Nette\DI\Compiler;
use Nette\DI\ContainerLoader;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;

require_once __DIR__ . '/../../../../tests/autoload.php';

$loader = new ContainerLoader(__DIR__ . '/../../../../var/tools/PHPUnit.DicTracingFixtures', true);
$className = $loader->load(
	static function (Compiler $compiler): void {
		$compiler->loadConfig(__DIR__ . '/wired-events.neon');
	},
	['wired-events', VendorDirectory::name()],
);

return ['default' => new $className()];
