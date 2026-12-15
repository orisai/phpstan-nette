<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use PHPStan\Analyser\InternalScopeFactoryFactory;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

final class AnalysedFileDependencyTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	/**
	 * Inside the walk the analysed file's own source is not handed over; outside it, it is a dependency of what the
	 * scope's file declares.
	 */
	public function testTheAnalysedFileItselfIsHandedOverOnlyOutsideTheWalk(): void
	{
		$container = self::getContainer();
		$collector = $container->getByType(ValueDependencyCollector::class);
		// @phpstan-ignore phpstanApi.classConstant (the scopes of a walk and of no walk)
		$scopes = $container->getByType(InternalScopeFactoryFactory::class);
		$inWalk = $scopes->create(static function (): void {
		})->create(ScopeContext::create(__FILE__));
		$outside = $scopes->create(null)->create(ScopeContext::create(__FILE__));
		$other = dirname(__DIR__) . '/Index/Fixtures/AllKinds.php';
		$recorder = new DependencyRecorder();
		$reads = static function () use ($recorder, $other): void {
			$recorder->record(__FILE__);
			$recorder->record($other);
		};

		$collector->startFile(__FILE__);
		$recorder->track($inWalk, $reads);
		self::assertSame(1, $recorder->handedOver(), 'the other file only');

		$recorder->track($outside, $reads);
		$collector->finishFile();
		self::assertSame(3, $recorder->handedOver(), 'both files outside the walk');
	}

}
