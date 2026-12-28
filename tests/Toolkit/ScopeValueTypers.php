<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Trace\Facts\ScopeFeed;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\ScopeWalks;
use OriPhpstan\Trace\Support\FileHashes;
use OriPhpstan\Trace\Support\FileRecords;
use OriPhpstan\Trace\Support\InstalledPackages;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanConfigSalt;
use PhpParser\Parser as PhpParser;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Dependency\DependencyResolver;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use function assert;

/** A ScopeValueTyper over a test container's services, without a persisted cache unless one is given. */
final class ScopeValueTypers
{

	private function __construct()
	{
	}

	public static function create(
		Container $container,
		?LatteAnalysisCache $cache = null,
		?Parser $parser = null,
		?OpenQuestions $questions = null,
		?OpenResolutions $resolutions = null
	): ScopeValueTyper
	{
		$parser ??= $container->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$phpParser = $container->getService('currentPhpVersionPhpParser');
		assert($phpParser instanceof PhpParser);
		$collector = $container->getByType(ValueDependencyCollector::class);

		$reflectionProvider = $container->getByType(ReflectionProvider::class);

		return new ScopeValueTyper(
			new ScopeWalks(
				$container->getByType(NodeScopeResolver::class),
				$container->getByType(ScopeFactory::class),
				$reflectionProvider,
				$container->getByType(DependencyResolver::class),
				$parser,
			),
			new ScopePass(new ScopeFeed($reflectionProvider, $container)),
			$collector,
			$parser,
			$container->getByType(TypeStringResolver::class),
			new PhpstanConfigSalt($container),
			new ValueDependencyLog($collector),
			new FileRecords(new FileHashes(), new InstalledPackages(), $phpParser, false),
			$cache,
			null,
			$questions,
			null,
			null,
			null,
			$resolutions,
		);
	}

}
