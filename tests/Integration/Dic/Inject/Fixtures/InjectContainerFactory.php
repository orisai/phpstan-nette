<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\DI\Extensions\InjectExtension;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;

final class InjectContainerFactory
{

	public static function create(): Container
	{
		$loader = new ContainerLoader(TempDirectory::path('orisai-inject'), true);
		$class = $loader->load(static function (Compiler $compiler): ?string {
			$compiler->addExtension('inject', new InjectExtension());
			$compiler->addConfig([
				'services' => [
					'dependency' => InjectDependency::class,
					'probe' => ['factory' => InjectProbeChild::class, 'inject' => true],
				],
			]);

			return null;
		}, 'inject');

		return new $class();
	}

}
