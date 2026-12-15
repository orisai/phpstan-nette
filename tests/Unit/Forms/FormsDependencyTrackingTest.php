<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use LogicException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Cache\FingerprintValidator;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Cache\FormsValueExtension;
use OriPhpstan\Nette\Forms\Component\InterproceduralShapeKey;
use OriPhpstan\Nette\Forms\Index\FileFactIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use PHPStan\Analyser\InternalScopeFactoryFactory;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\RecordingDependencyTracker;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestFileFinder;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function getcwd;

final class FormsDependencyTrackingTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private ?string $dir = null;

	protected function tearDown(): void
	{
		if ($this->dir !== null) {
			FileSystem::delete($this->dir);
			$this->dir = null;
		}
	}

	public function testEveryFileAndContributorSetTheComputationReadBecomesADependency(): void
	{
		$recorder = new DependencyRecorder();
		$tracker = new RecordingDependencyTracker();
		$ipKey = InterproceduralShapeKey::forMethodParam('App\\Presenter', 'handle', 0);

		$recorder->track($tracker, static function () use ($recorder, $ipKey): void {
			$recorder->record(__FILE__);
			// A store entry computed inside the tracked computation: its reads belong to both.
			$recorder->capture(static function () use ($recorder, $ipKey): void {
				$recorder->recordFingerprint($ipKey, 'fingerprint');
			});
		});

		self::assertSame(
			[
				[FormsValueExtension::class, FormsValueExtension::sourceKey(__FILE__)],
				[FormsValueExtension::class, FormsValueExtension::contributorsKey($ipKey)],
			],
			$tracker->values,
		);
		self::assertFalse($recorder->hasActiveFrame(), 'the tracked frame must be closed again');
	}

	/**
	 * A stored answer that read a contributor set stays valid only while the validator folds the same fingerprint;
	 * without a validator it is computed again.
	 */
	public function testAContributorFingerprintIsValidOnlyWhileTheValidatorFoldsTheSameOne(): void
	{
		$recorder = new DependencyRecorder();
		$ipKey = InterproceduralShapeKey::forMethodParam('App\\Presenter', 'handle', 0);
		[, $dependencies] = $recorder->capture(static function () use ($recorder, $ipKey): void {
			$recorder->recordFingerprint($ipKey, 'fingerprint');
		});

		self::assertFalse($recorder->stillValid($dependencies), 'no validator verifies nothing');

		$validator = new class implements FingerprintValidator {

			public string $current = 'fingerprint';

			public function currentFingerprint(string $ipKey): string
			{
				return $this->current;
			}

		};
		$recorder->setFingerprintValidator($validator);
		self::assertTrue($recorder->stillValid($dependencies));

		$validator->current = 'other';
		self::assertFalse($recorder->stillValid($dependencies), 'a changed contributor set');
	}

	public function testAMemoisedAnswerReplaysItsDependenciesIntoEveryLaterReader(): void
	{
		$recorder = new DependencyRecorder();
		[, $dependencies] = $recorder->capture(static function () use ($recorder): void {
			$recorder->record(__FILE__);
		});

		$tracker = new RecordingDependencyTracker();
		$recorder->track($tracker, static function () use ($recorder, $dependencies): void {
			$recorder->replay($dependencies);
		});

		self::assertSame([[FormsValueExtension::class, FormsValueExtension::sourceKey(__FILE__)]], $tracker->values);
	}

	/**
	 * A key handed over again in the same context and on the same side of the walk is skipped, and the collector ends
	 * with the same.
	 */
	public function testAKeyHandedOverAgainRecordsNothingNewAndIsSkipped(): void
	{
		$container = self::getContainer();
		$collector = $container->getByType(ValueDependencyCollector::class);
		// @phpstan-ignore phpstanApi.classConstant (the scopes of a walk and of no walk)
		$scopes = $container->getByType(InternalScopeFactoryFactory::class);
		$inWalk = $scopes->create(static function (): void {
		})->create(ScopeContext::create(__FILE__));
		$outside = $scopes->create(null)->create(ScopeContext::create(__FILE__));
		$outsideElsewhere = $scopes->create(null)->create(ScopeContext::create(__DIR__ . '/Elsewhere.php'));
		$steps = [
			[$inWalk, ['A', 'B']],
			[$inWalk, ['A', 'B']],
			[$inWalk, ['A']],
			[$outside, ['A']],
			[$outside, ['A', 'B']],
			[$outsideElsewhere, ['A']],
			[$inWalk, ['B']],
		];
		$run = static function (callable $recorderFor) use ($collector, $steps): array {
			$collector->startFile(__FILE__);
			foreach ($steps as [$scope, $classes]) {
				$recorder = $recorderFor();
				assert($recorder instanceof DependencyRecorder);
				$recorder->track($scope, static function () use ($recorder, $classes): void {
					foreach ($classes as $class) {
						$recorder->recordAbsentClass('Tests\\Missing\\' . $class);
					}
				});
			}

			return $collector->finishFile();
		};

		$shared = new DependencyRecorder();
		$deduplicated = $run(static fn (): DependencyRecorder => $shared);
		$everyKey = $run(static fn (): DependencyRecorder => new DependencyRecorder());

		self::assertSame($everyKey, $deduplicated);
		self::assertCount(2, $deduplicated['dependents'], 'the analysed file and the other scope\'s file');
		self::assertSame(5, $shared->handedOver(), 'A and B in the walk, A and B outside it, A outside it elsewhere');

		$collector->startFile(__FILE__);
		$shared->track($inWalk, static function () use ($shared): void {
			$shared->recordAbsentClass('Tests\\Missing\\A');
		});
		$collector->finishFile();
		self::assertSame(6, $shared->handedOver(), 'another file is analysed');
	}

	public function testAShapeSourceIsValuedByItsTokensNotItsLayout(): void
	{
		$file = $this->dir() . '/Builder.php';
		$key = FormsValueExtension::sourceKey($file);

		FileSystem::write(
			$file,
			"<?php\n/**\n * @orisai-nette-form-adds \$name\n */\nfunction a(\$form) { \$form->addText('x'); }\n",
		);
		$original = $this->extension()->getValue($key);

		FileSystem::write(
			$file,
			"<?php\n\t/**\n\t * @orisai-nette-form-adds \$name\n\t */\n// a comment\nfunction a(\$form)\n{\n\t\$form->addText('x'); /* another */\n}\n",
		);
		self::assertSame(
			$original,
			$this->extension()->getValue($key),
			'comments, whitespace and docblock layout carry no shape',
		);

		FileSystem::write(
			$file,
			"<?php\n/**\n * @orisai-nette-form-adds \$name\n */\nfunction a(\$form) { \$form->addText('y'); }\n",
		);
		self::assertNotSame($original, $this->extension()->getValue($key));

		FileSystem::write(
			$file,
			"<?php\n/**\n * @orisai-nette-form-adds \$label\n */\nfunction a(\$form) { \$form->addText('x'); }\n",
		);
		self::assertNotSame($original, $this->extension()->getValue($key), 'a doc comment tag is shape content');

		FileSystem::delete($file);
		self::assertSame('missing', $this->extension()->getValue($key));
	}

	public function testAShapeSourceUnderTheProjectRootIsStoredRelative(): void
	{
		$extension = $this->extension();
		$inside = FormsValueExtension::sourceKey((string) getcwd() . '/src/Builder.php');
		$outside = FormsValueExtension::sourceKey('/elsewhere/Builder.php');

		self::assertSame(FormsValueExtension::sourceKey('src/Builder.php'), $extension->keyToResultCache($inside));
		self::assertSame($inside, $extension->keyFromResultCache($extension->keyToResultCache($inside)));
		self::assertSame($outside, $extension->keyFromResultCache($extension->keyToResultCache($outside)));
	}

	public function testAContributorKeyIsValuedByTheCurrentFingerprint(): void
	{
		$ipKey = InterproceduralShapeKey::forMethodParam('App\\Nowhere', 'handle', 0);
		$index = $this->registrationIndex();

		self::assertSame(
			$index->fingerprint($ipKey),
			(new FormsValueExtension($index, (string) getcwd()))->getValue(
				FormsValueExtension::contributorsKey($ipKey),
			),
		);
	}

	private function extension(): FormsValueExtension
	{
		return new FormsValueExtension($this->registrationIndex(), (string) getcwd());
	}

	private function registrationIndex(): RegistrationIndex
	{
		$parser = self::getContainer()->getService('defaultAnalysisParser');
		assert($parser instanceof Parser);
		$cache = new FormShapeCache($this->dir() . '/store');

		return new RegistrationIndex(
			[__DIR__ . '/Index/Fixtures'],
			TestFileFinder::create((string) getcwd()),
			new FileFactIndex($cache, $parser, new RegistrationRecognizer()),
		);
	}

	private function dir(): string
	{
		if ($this->dir === null) {
			$this->dir = TempDirectory::path('forms-dependency-tracking');
			FileSystem::createDir($this->dir);
		}

		return $this->dir;
	}

	public function testReadsOutsideAFrameAndOfAMissingFileRecordNothing(): void
	{
		$recorder = new DependencyRecorder();
		$recorder->recordAbsentClass('App\\Missing');
		$recorder->recordFingerprint('key', 'fingerprint');
		$recorder->record(__FILE__);

		[, $dependencies] = $recorder->capture(static function () use ($recorder): void {
			$recorder->record(__DIR__ . '/missing-file.php');
			$recorder->recordAbsentClass('App\\Missing');
		});

		self::assertSame([DependencyRecorder::absentClassDependencyKey('App\\Missing') => ''], $dependencies);
	}

	public function testAFailedCaptureClosesItsFrame(): void
	{
		$recorder = new DependencyRecorder();

		try {
			$recorder->capture(static function (): void {
				throw new LogicException('failed');
			});
			self::fail('the failure must propagate');
		} catch (LogicException $e) {
			self::assertSame('failed', $e->getMessage());
		}

		self::assertFalse($recorder->hasActiveFrame());
	}

	public function testAKeyOfNoKnownKindIsValuedUnknown(): void
	{
		self::assertSame('unknown', $this->extension()->getValue('stale-key'));
	}

}
