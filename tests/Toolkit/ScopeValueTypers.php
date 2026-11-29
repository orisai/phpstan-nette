<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Dependency\DependencyResolver;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use function assert;

// A ScopeValueTyper over a test container's services, without a persisted cache unless one is given.
final class ScopeValueTypers
{

	private function __construct()
	{
	}

	public static function create(Container $container, ?LatteAnalysisCache $cache = null): ScopeValueTyper
	{
		$parser = $container->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$collector = $container->getByType(ValueDependencyCollector::class);

		return new ScopeValueTyper(
			$container->getByType(NodeScopeResolver::class),
			$container->getByType(ScopeFactory::class),
			$container->getByType(ReflectionProvider::class),
			$container->getByType(DependencyResolver::class),
			$collector,
			$parser,
			$container->getByType(TypeStringResolver::class),
			new PhpstanConfigSalt($container),
			new ValueDependencyLog($collector),
			$cache,
		);
	}

}
