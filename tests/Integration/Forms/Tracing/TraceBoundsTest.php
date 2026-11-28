<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedGridControl;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedGrowth;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedSpending;
use Tests\OriPhpstan\Nette\Toolkit\ShapeSnapshotAssertions;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function file_get_contents;
use function strrpos;
use function sys_get_temp_dir;
use function uniqid;

// What bounds a trace: a record joined with the paths going on from it keeps each written value once (a branch changing
// the control on one side used to double its written values), a vendor data grid building its inner form in loops and
// branches is traced without growth, and a trace entering more bodies than its budget ends open for the budget.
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
	private function shapes(): TracedFormShapes
	{
		$this->store = sys_get_temp_dir() . '/trace-bounds-' . uniqid('', true);
		FileSystem::createDir($this->store);
		$container = self::getContainer();
		$summaries = $container->getService('orisai.nette.tracing.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$parser = $container->getService('formShapeRecordingRichParser');
		assert($parser instanceof Parser);

		return new TracedFormShapes(
			self::createReflectionProvider(),
			$summaries,
			$container->getService('formControlValueTypeReader'),
			new FormShapeCache($this->store),
			$parser,
			$container->getService('registrationIndex'),
			$container->getService('orisai.nette.forms.subclasses'),
			[__DIR__ . '/Fixtures', dirname(__DIR__, 3) . '/Doubles'],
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
