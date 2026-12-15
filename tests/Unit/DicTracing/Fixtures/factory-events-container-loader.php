<?php declare(strict_types = 1);

use Nette\DI\Compiler;
use Nette\DI\CompilerExtension;
use Nette\DI\ContainerLoader;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\PhpGenerator\Literal;
use Nette\PhpGenerator\PhpLiteral;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\WiredEventsHandler;

require_once __DIR__ . '/../../../../tests/autoload.php';

$loader = new ContainerLoader(__DIR__ . '/../../../../var/tools/PHPUnit.DicTracingFixtures', true);
$className = $loader->load(
	static function (Compiler $compiler): void {
		$compiler->loadConfig(__DIR__ . '/factory-events.neon');
		$compiler->addExtension('closureAppend', new class extends CompilerExtension {

			public function beforeCompile(): void
			{
				$widget = $this->getContainerBuilder()->getDefinition('widget');
				assert($widget instanceof ServiceDefinition);
				if (PHP_VERSION_ID >= 80_400 && property_exists($widget, 'lazy')) {
					$widget->lazy = true;
				}

				$literal = class_exists(Literal::class) ? Literal::class : PhpLiteral::class;
				$widget->addSetup('$onLoad[]', [
					new $literal(
						'[new \\' . WiredEventsHandler::class . "(function () {\n\treturn 1;\n}), 'rendered']",
					),
				]);
				$presenter = $this->getContainerBuilder()->getDefinition('presenter');
				assert($presenter instanceof ServiceDefinition);
				$presenter->addSetup('$onRender[]', [
					new $literal(
						'[new \\' . WiredEventsHandler::class
							. "(function () {\n\tfunction inner(): void\n\t{\n\t}\n\n\treturn 1;\n}), 'rendered']",
					),
				]);
			}

		});
	},
	['factory-events', PHP_VERSION_ID >= 80_400, VendorDirectory::name()],
);

return ['default' => new $className()];
