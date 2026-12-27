<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\Forms\Tracing\FactoryFormsAhead;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedCsvExportControl;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedExportControl;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedGridControl;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedGrowth;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedSpending;
use Tests\OriPhpstan\Nette\Toolkit\ShapeSnapshotAssertions;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_map;
use function assert;
use function basename;
use function dirname;
use function file_get_contents;
use function in_array;
use function serialize;
use function strrpos;
use function unserialize;

/**
 * What bounds a trace: a joined record keeps each written value once, a vendor grid's loops and branches do not grow
 * it, and a trace over its body budget ends open.
 */
final class TraceBoundsTest extends PHPStanTestCase
{

	use ShapeSnapshotAssertions;
	use VersionGroupGate;

	private ?string $store = null;

	protected function tearDown(): void
	{
		parent::tearDown();
		if ($this->store !== null) {
			FileSystem::delete($this->store);
		}
	}

	// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
	public function testBranchesChangingAControlAfterItsWritesKeepEachWrittenValueOnce(): void
	{
		$shapes = $this->shapes();
		$answer = $shapes->shapeOf(TracedGrowth::class, 'branches');
		self::assertNotNull($answer->getShape());
		self::assertSame(
			'{"class":"Nette\\\\Forms\\\\Form","open":[],"openNames":[],"mapped":null,"slots":{'
			. '"name":{"value":"1|string","validated":"string","presence":"happens","flags":"omaybe","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]}},'
			. '"types":[],"containers":[],"replicators":[]}',
			TracedShapeJson::describe($answer->getShape()),
		);
		self::assertSame(0, $shapes->spentTraces());
	}

	public function testTheInnerFormOfAVendorGridIsTracedWithinTheBudget(): void
	{
		$shapes = $this->shapes();
		$file = (string) file_get_contents(__DIR__ . '/Fixtures/TracedGridControl.php');
		$local = $shapes->local(
			TracedGridControl::class,
			'renderExport',
			'form',
			(int) strrpos($file, '$form->getValues()'),
		);
		self::assertNotNull($local->getShape());
		$text = '"value":"bool|float|int|string|Stringable","validated":"string","presence":"maybe","flags":"onever","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]}';
		self::assertSame(
			'{"class":"Nette\\\\Forms\\\\Form","open":[],"openNames":[],"mapped":null,"slots":{'
			. '"count":{"value":"10|20|50|null","validated":"10|20|50|null","presence":"happens","flags":"omaybe","class":["Nette\\\\Forms\\\\Controls\\\\SelectBox"]}},'
			. '"types":[],"containers":{'
			. '"buttons":{"presence":"happens","shape":{"class":"Nette\\\\Forms\\\\Container","open":[],"openNames":[],"mapped":null,"slots":[],'
			. '"types":{"search":"Nette\\\\Forms\\\\Controls\\\\SubmitButton/happens","reset":"Nette\\\\Forms\\\\Controls\\\\SubmitButton/happens"},"containers":[],"replicators":[]}},'
			. '"filters":{"presence":"maybe","shape":{"class":"Nette\\\\Forms\\\\Container","open":["dynamic_name"],"openNames":["dynamic_name"],"mapped":null,"slots":{'
			. '"created":{' . $text . ',"note":{' . $text . ',"project":{' . $text . ',"user":{' . $text . ',"login":{' . $text . ',"last":{' . $text
			. ',"first":{' . $text . ',"changed":{' . $text . ',"parcel":{' . $text . ',"state":{' . $text . ',"type":{' . $text . ',"serial":{' . $text . '},'
			. '"types":[],"containers":[],"replicators":[]}}},"replicators":[]}',
			TracedShapeJson::describe($local->getShape()),
		);
		self::assertSame(0, $shapes->spentTraces());
	}

	public function testATraceSpendingItsBudgetEndsOpenForIt(): void
	{
		$shapes = $this->shapes();
		$answer = $shapes->shapeOf(TracedSpending::class, 'spending');
		$shape = $answer->getShape();
		self::assertNotNull($shape);
		self::assertSame(1, $shapes->spentTraces());
		self::assertContains(UnknownReason::TRACE_BUDGET, $shape->getUnknown()->getReasons());
		self::assertContains(UnknownReason::TRACE_BUDGET, UnknownReason::LOST_FIELD_UNKNOWN_REASONS);
		self::assertShape(
			$shape,
			"Nette\\Forms\\Form{\n"
			. "  after: Nette\\Forms\\Controls\\TextInput<bool|float|int|string|Stringable|null, string>,\n"
			. "  before: Nette\\Forms\\Controls\\TextInput<bool|float|int|string|Stringable|null, string>,\n"
			. "  deep: Nette\\Forms\\Controls\\TextInput<bool|float|int|string|Stringable|null, string>,\n"
			. "  ...<IComponent> (the trace spent its budget),\n"
			. '}',
		);
	}

	// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	// A store of its own, so every answer is computed and the counts hold on every run.
	public function testTheAnswerJoinedOverSubclassesIsValidWhileTheVendorFilesTheirTracesReadAre(): void
	{
		$shape = $this->shapes()->shapeOf(TracedExportControl::class, 'export')->getShape();
		self::assertNotNull($shape);
		self::assertArrayHasKey('delimiter', $shape->getSlots());

		$answers = [];
		foreach (Finder::findFiles('*.ser')->from($this->store) as $file) {
			$entry = unserialize(FileSystem::read((string) $file));
			self::assertIsArray($entry);
			if ($entry['v'] instanceof ShapeAnswer) {
				$answers[] = array_map(static fn ($file): string => basename((string) $file), array_keys($entry['d']));
			}
		}

		self::assertCount(2, $answers);
		foreach ($answers as $validation) {
			self::assertContains('TracedVendorExport.php', $validation);
			self::assertContains('TracedCsvExportControl.php', $validation);
		}
	}

	/**
	 * A peer completing a cycle stores the answer of a subclass with what every member of the cycle depends on.
	 */
	public function testTheJoinedAnswerDependsOnWhatAPeerStoredTheAnswerOfASubclassWith(): void
	{
		$shapes = $this->shapes();
		$shapes->shapeOf(TracedCsvExportControl::class, 'export');
		$absent = DependencyRecorder::absentClassDependencyKey('TracedMissing');
		$own = [];
		foreach (Finder::findFiles('*.ser')->from($this->store) as $file) {
			$entry = unserialize(FileSystem::read((string) $file));
			self::assertIsArray($entry);
			self::assertArrayNotHasKey($absent, $entry['d']);
			$entry['d'][$absent] = '';
			FileSystem::write((string) $file, serialize($entry));
			$own[] = basename((string) $file);
		}

		self::assertCount(1, $own);
		self::assertNotNull($shapes->shapeOf(TracedExportControl::class, 'export')->getShape());

		$joined = [];
		foreach (Finder::findFiles('*.ser')->from($this->store) as $file) {
			if (!in_array(basename((string) $file), $own, true)) {
				$entry = unserialize(FileSystem::read((string) $file));
				self::assertIsArray($entry);
				self::assertIsArray($entry['d']);
				self::assertInstanceOf(ShapeAnswer::class, $entry['v']);
				self::assertArrayHasKey($absent, $entry['v']->getDependencies());
				self::assertArrayHasKey($absent, $entry['d']);
				$joined[] = array_map(static fn ($key): string => basename((string) $key), array_keys($entry['d']));
			}
		}

		self::assertCount(1, $joined);
		self::assertContains('TracedVendorExport.php', $joined[0]);
	}

	public function testOnlyAMethodWithABodyIsTracedForWhatItAdds(): void
	{
		$questions = new OpenQuestions();
		$shapes = $this->shapes($questions);
		foreach ([
			['Missing', 'actionEdit'],
			[TracedCsvExportControl::class, 'actionEdit'],
			[TracedExportControl::class, 'createComponentExport'],
		] as [$class, $method]) {
			$shapes->settleOutside($class . "\0" . $method . "\0export\0");
		}

		// A factory adds nothing to its own form from outside.
		$shapes->settleOutside(TracedCsvExportControl::class . "\0createComponentExport\0export\0built");
		self::assertArrayNotHasKey('forms outside adds', $questions->computations());

		$shapes->settleOutside(TracedCsvExportControl::class . "\0createComponentExport\0export\0");
		$shapes->settleOutside(TracedCsvExportControl::class . "\0createComponentExport\0export\0");
		self::assertSame(1, $questions->computations()['forms outside adds'] ?? 0);
	}

	public function testOnlyAFactoryDeclaringAFormIsAskedAhead(): void
	{
		$questions = new OpenQuestions();
		$index = self::getContainer()->getService('registrationIndex');
		assert($index instanceof RegistrationIndex);
		$ahead = new FactoryFormsAhead(true, $index, $this->shapes($questions), self::createReflectionProvider());
		$ahead->settle("Missing\0export");
		$ahead->settle(TracedExportControl::class . "\0missing");
		self::assertArrayNotHasKey('forms answer', $questions->computations());

		$ahead->settle(TracedCsvExportControl::class . "\0export");
		self::assertGreaterThan(0, $questions->computations()['forms answer'] ?? 0);

		$disabled = new FactoryFormsAhead(false, $index, $this->shapes(), self::createReflectionProvider());
		self::assertSame([[], []], [$disabled->questions(), $disabled->lateQuestions()]);
	}

	private function shapes(?OpenQuestions $questions = null): TracedFormShapes
	{
		$this->store = TempDirectory::path('trace-bounds');
		FileSystem::createDir($this->store);
		$container = self::getContainer();
		$summaries = $container->getService('orisai.trace.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$parser = $container->getService('formShapeRecordingRichParser');
		assert($parser instanceof Parser);
		$recorder = $container->getService('formShapeDependencyRecorder');
		assert($recorder instanceof DependencyRecorder);

		return new TracedFormShapes(
			self::createReflectionProvider(),
			$summaries,
			$container->getService('formControlValueTypeReader'),
			new FormShapeCache($this->store, $recorder),
			$parser,
			$container->getService('registrationIndex'),
			$container->getService('orisai.nette.forms.subclasses'),
			[__DIR__ . '/Fixtures', dirname(__DIR__, 3) . '/Doubles'],
			[],
			null,
			$questions,
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/trace-bounds.neon'];
	}

}
