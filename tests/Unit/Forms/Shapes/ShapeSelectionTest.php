<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Shapes;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\StringType;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// The trace is asked only where the indexed shape leaves something open: never for a closed one, also through its
// containers and replicators, and what a traced answer depends on reaches the reader whichever answer is taken.
final class ShapeSelectionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheTraceIsAskedForEveryReadAClosedIndexedShapeTakingOnlyItsPossibleNames(): void
	{
		$traced = new class implements FormShapes {

			/** @var list<string> */
			private array $asked = [];

			/**
			 * @return list<string>
			 */
			public function getAsked(): array
			{
				return $this->asked;
			}

			public function shapeOf(string $ownerClass, string $path): ShapeAnswer
			{
				$this->asked[] = $path;

				return new ShapeAnswer(null, [], ['/traced.php' => 'hash']);
			}

			public function handlerParam(string $class, string $method, int $index): ShapeAnswer
			{
				$this->asked[] = $method;

				return new ShapeAnswer(null, [], []);
			}

			public function property(string $class, string $property): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function factoryMethod(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function buttonForm(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function script(string $file, string $variable, int $at): LocalAnswer
			{
				return new LocalAnswer(null, null, []);
			}

			public function local(string $class, string $method, string $variable, int $at): LocalAnswer
			{
				return new LocalAnswer(null, null, []);
			}

			/**
			 * @return non-empty-list<string>|null
			 */
			public function handlerFactories(string $class, string $method): ?array
			{
				return null;
			}

		};
		$recorder = new DependencyRecorder();
		$selection = new ShapeSelection(true, $traced, self::createReflectionProvider(), $recorder);
		$closed = FormShape::empty(Form::class)->withSlotsAndContainers([
			'a' => new ComponentSlot('a', new StringType(), Certainty::HAPPENS, [], TextInput::class),
			'b' => new ComponentSlot('b', new StringType(), Certainty::MAYBE, [], TextInput::class),
		], []);
		$open = $closed->withUnknownReason(UnknownReason::REBIND_UNPROVEN);
		$openName = $closed->withNameReason(UnknownReason::REGISTERED_OUTSIDE_FACTORY);
		$openContainer = $closed->withContainer('box', $open);
		$openRow = new FormShape(
			Form::class,
			[],
			[],
			['rows' => new ReplicatorShape($closed, $open)],
			new UnknownInfo(),
			[],
		);

		[[$kept], $closedDependencies] = $recorder->capture(static fn (): array => [
			$selection->component('Owner', 'closed', $closed),
			$selection->component('Owner', 'nested', $closed->withContainer('box', $closed)),
			$selection->handler('Owner', 'closedHandler', 0, $closed),
		]);
		self::assertSame($closed, $kept, 'a closed indexed shape the trace adds no possible name to is kept');
		self::assertSame(['closed', 'nested', 'closedHandler'], $traced->getAsked());
		self::assertSame(['/traced.php' => 'hash'], $closedDependencies);

		[, $openDependencies] = $recorder->capture(static fn (): array => [
			$selection->component('Owner', 'none', null),
			$selection->component('Owner', 'open', $open),
			$selection->component('Owner', 'openName', $openName),
			$selection->component('Owner', 'openContainer', $openContainer),
			$selection->component('Owner', 'openRow', $openRow),
			$selection->handler('Owner', 'openHandler', 0, $open),
		]);
		self::assertSame(
			['closed', 'nested', 'closedHandler', 'none', 'open', 'openName', 'openContainer', 'openRow', 'openHandler'],
			$traced->getAsked(),
		);
		self::assertSame(['/traced.php' => 'hash'], $openDependencies);
	}

	// A local's read takes the trace's form at the read where the trace's form at the body's end is at least as
	// precise as the old engine's; otherwise the old engine's, with the names the trace says may be there.
	public function testALocalTakesTheFormAtTheReadWhereTheTraceIsAtLeastAsPrecise(): void
	{
		$a = new ComponentSlot('a', new StringType(), Certainty::HAPPENS, [], TextInput::class);
		$b = new ComponentSlot('b', new StringType(), Certainty::HAPPENS, [], TextInput::class);
		$end = FormShape::empty(Form::class)->withSlotsAndContainers(['a' => $a, 'b' => $b], []);
		$atRead = FormShape::empty(Form::class)->withSlotsAndContainers(['a' => $a], []);
		$open = $end->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
		$answers = [
			'equal' => new LocalAnswer($atRead, $end, ['/body.php' => 'hash']),
			'lessPrecise' => new LocalAnswer($atRead, $open, ['/body.php' => 'hash']),
			'unknown' => new LocalAnswer(null, $end, ['/body.php' => 'hash']),
		];
		$traced = new class ($answers) implements FormShapes {

			/** @var array<string, LocalAnswer> */
			private array $answers;

			/**
			 * @param array<string, LocalAnswer> $answers
			 */
			public function __construct(array $answers)
			{
				$this->answers = $answers;
			}

			public function shapeOf(string $ownerClass, string $path): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function handlerParam(string $class, string $method, int $index): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function property(string $class, string $property): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function factoryMethod(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function buttonForm(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function script(string $file, string $variable, int $at): LocalAnswer
			{
				return new LocalAnswer(null, null, []);
			}

			public function local(string $class, string $method, string $variable, int $at): LocalAnswer
			{
				return $this->answers[$method];
			}

			/**
			 * @return non-empty-list<string>|null
			 */
			public function handlerFactories(string $class, string $method): ?array
			{
				return null;
			}

		};
		$recorder = new DependencyRecorder();
		$selection = new ShapeSelection(true, $traced, self::createReflectionProvider(), $recorder);
		[[$equal, $lessPrecise, $unknown], $dependencies] = $recorder->capture(static fn (): array => [
			$selection->local('Owner', 'equal', 'form', 10, $end),
			$selection->local('Owner', 'lessPrecise', 'form', 10, $end),
			$selection->local('Owner', 'unknown', 'form', 10, $end),
		]);
		self::assertSame($atRead, $equal, 'the form at the read, which does not hold `b` yet');
		self::assertSame($end, $lessPrecise);
		self::assertSame($end, $unknown);
		self::assertSame(['/body.php' => 'hash'], $dependencies);
		self::assertSame($end, (new ShapeSelection(false, $traced, self::createReflectionProvider(), $recorder))->local(
			'Owner',
			'equal',
			'form',
			10,
			$end,
		));
	}

	// The pairing takes a closed traced form without the indexed walk, an open one only where it is at least as precise
	// as the indexed one: never a name the indexed form certainly holds given up for the trace's open, empty form.
	public function testThePairingNeverTakesATracedFormLessPreciseThanTheIndexedOne(): void
	{
		$a = new ComponentSlot('a', new StringType(), Certainty::HAPPENS, [], TextInput::class);
		$b = new ComponentSlot('b', new StringType(), Certainty::MAYBE, [], TextInput::class);
		$closed = FormShape::empty(Form::class)->withSlotsAndContainers(['a' => $a], []);
		$unresolved = FormShape::empty(Form::class)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN);
		$openWithA = $closed->withUnknownReason(UnknownReason::UNFOLLOWED_CALL);
		$answers = [
			'closed' => $closed,
			'unresolved' => $unresolved,
			'unresolvedNoIndexed' => $unresolved,
			'openPrecise' => $openWithA->withSlotsAndContainers(['a' => $a, 'b' => $b], []),
			'none' => null,
		];
		$traced = new class ($answers) implements FormShapes {

			/** @var array<string, FormShape|null> */
			private array $answers;

			/**
			 * @param array<string, FormShape|null> $answers
			 */
			public function __construct(array $answers)
			{
				$this->answers = $answers;
			}

			public function shapeOf(string $ownerClass, string $path): ShapeAnswer
			{
				return new ShapeAnswer($this->answers[$path], [], ['/traced.php' => 'hash']);
			}

			public function handlerParam(string $class, string $method, int $index): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function property(string $class, string $property): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function factoryMethod(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function buttonForm(string $class, string $method): ShapeAnswer
			{
				return new ShapeAnswer(null, [], []);
			}

			public function script(string $file, string $variable, int $at): LocalAnswer
			{
				return new LocalAnswer(null, null, []);
			}

			public function local(string $class, string $method, string $variable, int $at): LocalAnswer
			{
				return new LocalAnswer(null, null, []);
			}

			/**
			 * @return non-empty-list<string>|null
			 */
			public function handlerFactories(string $class, string $method): ?array
			{
				return null;
			}

		};
		$recorder = new DependencyRecorder();
		$selection = new ShapeSelection(true, $traced, self::createReflectionProvider(), $recorder);
		$walks = 0;
		$indexed = static function () use (&$walks, $openWithA): FormShape {
			$walks++;

			return $openWithA;
		};
		$indexedClosed = static function () use (&$walks, $closed): FormShape {
			$walks++;

			return $closed;
		};

		[$paired, $dependencies] = $recorder->capture(static fn (): array => [
			'closed' => $selection->paired('Owner', 'closed', $indexed),
			'unresolved' => $selection->paired('Owner', 'unresolved', $indexedClosed),
			'unresolvedNoIndexed' => $selection->paired(
				'Owner',
				'unresolvedNoIndexed',
				static fn (): ?FormShape => null,
			),
			'openPrecise' => $selection->paired('Owner', 'openPrecise', $indexed),
			'none' => $selection->paired('Owner', 'none', $indexed),
		]);
		self::assertSame([$closed, true], $paired['closed']);
		self::assertSame([$closed, false], $paired['unresolved'], 'the closed indexed form keeps the certain `a`');
		self::assertSame([$unresolved, true], $paired['unresolvedNoIndexed']);
		self::assertSame([$answers['openPrecise'], true], $paired['openPrecise']);
		self::assertSame([$openWithA, false], $paired['none']);
		self::assertSame(3, $walks, 'the indexed walk runs only for an open or missing traced form');
		self::assertSame(['/traced.php' => 'hash'], $dependencies);
		self::assertSame(
			[$closed, false],
			(new ShapeSelection(false, $traced, self::createReflectionProvider(), $recorder))->paired(
				'Owner',
				'closed',
				$indexedClosed,
			),
		);
	}

}
