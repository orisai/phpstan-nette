<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Nette\DI\Extensions\InjectExtension;
use function sys_get_temp_dir;
use function uniqid;

final class InjectContainerFactory
{

	public static function create(): Container
	{
		$loader = new ContainerLoader(sys_get_temp_dir() . '/' . uniqid('orisai-inject-', true), true);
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
