<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedOwner;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity\ParityShapes;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function realpath;

// The forms domain on the tracing core: a form's shape from the modelled calls of its builder, also one built by a
// static factory, a trait method or a generated factory, a replicator's chained adds and its row, and the form a
// handler method is given.
final class TracedFormShapesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
	public function testTheModifiersOfTheBuilder(): void
	{
		$answer = self::shapes()->shapeOf(TracedOwner::class, 'modifiers');
		self::assertNotNull($answer->getShape());
		self::assertSame(
			'{"class":"Nette\\\\Forms\\\\Form","open":[],"openNames":[],"mapped":null,"slots":{'
			. '"required":{"value":"string","validated":"string","presence":"happens","flags":"Ronever","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"nullable":{"value":"non-empty-string|null","validated":"non-empty-string|null","presence":"happens","flags":"Nonevers1","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"omitted":{"value":"string","validated":"string","presence":"happens","flags":"ohappenss1","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"cast":{"value":"int|string","validated":"\'\'|int","presence":"happens","flags":"onevers1","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"conditional":{"value":"int|string","validated":"int|string","presence":"happens","flags":"onevers1","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"choice":{"value":"\'a\'|\'b\'|null","validated":"\'a\'|\'b\'|null","presence":"happens","flags":"onevers1","class":["Nette\\\\Forms\\\\Controls\\\\SelectBox"]},'
			. '"written":{"value":"5|string","validated":"string","presence":"happens","flags":"onevers1","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]}},'
			. '"types":{"send":"Nette\\\\Forms\\\\Controls\\\\SubmitButton/happens"},"containers":[],"replicators":[]}',
			ParityShapes::describe($answer->getShape()),
		);
		self::assertSame(
			[realpath(__DIR__ . '/Fixtures/TracedBuilding.php'), realpath(__DIR__ . '/Fixtures/TracedOwner.php')],
			$answer->getReadFiles(),
		);
	}

	// Each call of a helper creates its own control: a modifier through one call reaches no other's.
	public function testTheControlsOfEachCallOfAHelperAreTheirOwn(): void
	{
		$answer = self::shapes()->shapeOf(TracedOwner::class, 'helper');
		self::assertNotNull($answer->getShape());
		self::assertSame(
			'{"class":"Nette\\\\Forms\\\\Form","open":[],"openNames":[],"mapped":null,"slots":{'
			. '"first":{"value":"string","validated":"string","presence":"happens","flags":"Ronever","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]},'
			. '"second":{"value":"string","validated":"string","presence":"happens","flags":"onever","class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]}},'
			. '"types":[],"containers":[],"replicators":[]}',
			ParityShapes::describe($answer->getShape()),
		);
	}

	// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	public function testTheFormABuilderOutsideTheFactoryCreates(): void
	{
		$shapes = self::shapes();
		$described = [];
		foreach (['static', 'trait', 'generated'] as $path) {
			$answer = $shapes->shapeOf(TracedOwner::class, $path);
			self::assertNotNull($answer->getShape());
			$described[$path] = $answer->getShape()->getClassName() . $answer->getShape()->describe(
				VerbosityLevel::precise(),
			);
		}

		self::assertSame(
			[
				'static' => 'Nette\Forms\Form{fromStatic: int|string|null}',
				'trait' => 'Nette\Forms\Form{fromTrait: bool}',
				'generated' => 'Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedForm{fromConstructor: string}',
			],
			$described,
		);
	}

	public function testAReplicatorKeepsTheChainedAddsAndItsRow(): void
	{
		$answer = self::shapes()->shapeOf(TracedOwner::class, 'dynamic');
		self::assertNotNull($answer->getShape());
		$replicator = $answer->getShape()->getReplicators()['rows'];
		self::assertSame(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string}',
			$replicator->getInner()->getClassName() . $replicator->getInner()->describe(VerbosityLevel::precise()),
		);
		self::assertSame(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomReplicatorContainer',
			$replicator->getOwn()->getClassName(),
		);
		self::assertSame(
			['add' => 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton'],
			$replicator->getOwn()->getComponentTypes(),
		);
	}

	public function testAHandlerIsGivenTheFormItIsAppendedTo(): void
	{
		$shapes = self::shapes();
		$handler = $shapes->handlerParam(TracedOwner::class, 'succeeded', 0);
		$builder = $shapes->shapeOf(TracedOwner::class, 'modifiers');
		self::assertNotNull($handler->getShape());
		self::assertNotNull($builder->getShape());
		self::assertSame(ParityShapes::describe($builder->getShape()), ParityShapes::describe($handler->getShape()));
		self::assertNull($shapes->handlerParam(TracedOwner::class, 'succeeded', 1)->getShape());
		self::assertNull($shapes->handlerParam(TracedOwner::class, 'createComponentStatic', 0)->getShape());
	}

	// A handler appended to a form that may be an object the trace does not know is given a form whose fields may be any.
	public function testAHandlerAppendedToAnUnknownObjectIsOpen(): void
	{
		$shapes = self::shapes();
		$maybe = $shapes->handlerParam(TracedOwner::class, 'maybeKnownSucceeded', 0);
		$unknown = $shapes->handlerParam(TracedOwner::class, 'unknownSucceeded', 0);
		self::assertNotNull($maybe->getShape());
		self::assertNotNull($unknown->getShape());
		self::assertSame(
			'{"class":"Nette\\\\Forms\\\\Form","open":["unresolved_origin"],"openNames":[],"mapped":null,"slots":{'
			. '"known":{"value":"string","validated":"string","presence":"maybe","flags":"onever",'
			. '"class":["Nette\\\\Forms\\\\Controls\\\\TextInput"]}},'
			. '"types":[],"containers":[],"replicators":[]}',
			ParityShapes::describe($maybe->getShape()),
		);
		self::assertSame(
			'{"class":null,"open":["unresolved_origin"],"openNames":[],"mapped":null,"slots":[],"types":[],"containers":[],"replicators":[]}',
			ParityShapes::describe($unknown->getShape()),
		);
	}

	// An add method tagged `@form-replicator` is what its tag says; one tagged `@form-adds` adds the tag's class under
	// the tag's parameter, with the modifiers its body calls, one tag or several.
	public function testATaggedAddMethodIsItsTag(): void
	{
		$answer = self::shapes()->shapeOf(TracedOwner::class, 'tagged');
		self::assertNotNull($answer->getShape());
		self::assertSame(
			'Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedTaggedForm{note: string, sneaky: string, '
			. 'nick: non-empty-string|null, one: string, two: int|string|null, rows: array<int, '
			. 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>}',
			$answer->getShape()->getClassName() . $answer->getShape()->describe(VerbosityLevel::precise()),
		);
		self::assertSame(
			'Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures\TracedRows',
			$answer->getShape()->getComponentTypes()['rows'] ?? null,
		);
		self::assertSame('Nette\Forms\Controls\TextArea', $answer->getShape()->getSlots()['note']->getControlClass());
		self::assertSame('Nette\Forms\Controls\TextArea', $answer->getShape()->getSlots()['one']->getControlClass());
		self::assertSame('Nette\Forms\Controls\SelectBox', $answer->getShape()->getSlots()['two']->getControlClass());
	}

	// A form whose origin the trace cannot establish (a value code outside the trace returns) is open, never closed empty.
	public function testAFormOfUnknownOriginIsOpen(): void
	{
		$answer = self::shapes()->shapeOf(TracedOwner::class, 'opaque');
		self::assertNotNull($answer->getShape());
		self::assertSame(
			'{"class":"Tests\\\\OriPhpstan\\\\Nette\\\\Doubles\\\\Forms\\\\Form\\\\ApplicationForm","open":["unresolved_origin"],'
			. '"openNames":[],"mapped":null,"slots":[],"types":[],"containers":[],"replicators":[]}',
			ParityShapes::describe($answer->getShape()),
		);
	}

	private static function shapes(): FormShapes
	{
		$container = self::getContainer();
		$summaries = $container->getService('orisai.nette.tracing.methodSummaries');
		assert($summaries instanceof MethodSummaries);
		$parser = $container->getService('formShapeRecordingRichParser');
		assert($parser instanceof Parser);

		return new TracedFormShapes(
			self::createReflectionProvider(),
			$summaries,
			$container->getService('formControlValueTypeReader'),
			$container->getService('formShapeCache'),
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
