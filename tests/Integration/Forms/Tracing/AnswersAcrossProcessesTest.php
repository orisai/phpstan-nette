<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedOwner;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TracedShapesForTests;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_sum;
use function assert;
use function dirname;
use function flock;
use function fopen;
use function function_exists;
use function getmypid;
use function pcntl_fork;
use function pcntl_waitpid;
use function posix_kill;
use function range;
use function serialize;
use function unserialize;
use const LOCK_EX;
use const LOCK_SH;
use const LOCK_UN;

/**
 * An answer several processes ask for at once is computed by one of them, the others wait for it and read it.
 */
final class AnswersAcrossProcessesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const PROCESSES = 4;

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
			self::markTestSkipped('Forking needs the pcntl and posix extensions.');
		}

		$this->dir = TempDirectory::path('orisai-answers-across-processes');
		FileSystem::createDir($this->dir);
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testAnAnswerIsComputedByOneOfTheProcessesAsking(): void
	{
		$alone = self::answers($this->shapes('alone'));
		self::assertGreaterThan(1, $alone[0]);

		$gate = fopen($this->dir . '/gate', 'c');
		self::assertNotFalse($gate);
		flock($gate, LOCK_EX);
		$children = [];
		foreach (range(1, self::PROCESSES) as $i) {
			$child = pcntl_fork();
			if ($child === 0) {
				$shapes = $this->shapes('shared');
				$waiting = fopen($this->dir . '/gate', 'c');
				if ($waiting !== false) {
					flock($waiting, LOCK_SH);
				}

				FileSystem::write($this->dir . '/answers-' . $i, serialize(self::answers($shapes)));
				// Ends without the shutdown functions and destructors of the test runner.
				posix_kill((int) getmypid(), 9);
			}

			$children[] = $child;
		}

		flock($gate, LOCK_UN);
		$computed = [];
		foreach ($children as $i => $child) {
			pcntl_waitpid($child, $status);
			$answers = unserialize(FileSystem::read($this->dir . '/answers-' . ($i + 1)));
			self::assertIsArray($answers);
			$computed[] = $answers[0];
			self::assertEquals($alone[1], $answers[1]);
		}

		self::assertSame($alone[0], array_sum($computed));
	}

	/** The handler rests on the trace of the form it is registered on, which the form's own answer rests on too. */
	public function testAnAnswerHasTheSameDependenciesWhicheverIsAskedFirst(): void
	{
		$formFirst = $this->shapes('form-first');
		$form = $formFirst->shapeOf(TracedOwner::class, 'modifiers');
		$handler = $formFirst->handlerParam(TracedOwner::class, 'succeeded', 0);
		$handlerFirst = $this->shapes('handler-first');

		self::assertEquals($handler, $handlerFirst->handlerParam(TracedOwner::class, 'succeeded', 0));
		self::assertEquals($form, $handlerFirst->shapeOf(TracedOwner::class, 'modifiers'));
	}

	/**
	 * @return array{int, list<ShapeAnswer>} how many answers were computed, and the answers asked for
	 */
	private static function answers(TracedFormShapes $shapes): array
	{
		$answers = [
			$shapes->shapeOf(TracedOwner::class, 'modifiers'),
			$shapes->handlerParam(TracedOwner::class, 'succeeded', 0),
			$shapes->factoryMethod(TracedOwner::class, 'createComponentHelper'),
			$shapes->shapeOf(TracedOwner::class, 'dynamic'),
		];

		return [$shapes->computedAnswers(), $answers];
	}

	private function shapes(string $store): TracedFormShapes
	{
		$container = self::getContainer();
		$cache = $container->getService('formShapeCache');
		assert($cache instanceof FormShapeCache);
		// The one the container's recorder validates the stored answers against.
		$index = $container->getService('registrationIndex');
		assert($index instanceof RegistrationIndex);

		return TracedShapesForTests::create(
			$container,
			new FormShapeCache($this->dir . '/' . $store, $cache->recorder(), 'code'),
			[__DIR__ . '/Fixtures', dirname(__DIR__, 3) . '/Doubles'],
			$index,
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-test.neon'];
	}

}
