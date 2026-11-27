<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService\AgreementControl;
use Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService\ContractControl;
use Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService\ServiceForm;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function assert;
use function dirname;

// `$this->formFactory->createForm()` in a body of an abstract base declaring the factory service as a private property,
// run for a final subclass: the property is the base's whichever class runs the body, so the form is the one the
// factory creates and holds every name the base and the subclass's hook add, never an open form of unknown origin.
final class PrivateFactoryPropertyTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheFormOfAFactoryServiceInAPrivatePropertyOfTheBaseHoldsWhatTheBuildersAdd(): void
	{
		$shapes = self::shapes();
		$agreement = $shapes->shapeOf(AgreementControl::class, 'form')->getShape();
		$contract = $shapes->shapeOf(ContractControl::class, 'form')->getShape();
		assert($agreement instanceof FormShape && $contract instanceof FormShape);

		foreach ([$agreement, $contract] as $shape) {
			self::assertSame(ServiceForm::class, $shape->getClassName());
			self::assertNotContains(UnknownReason::UNRESOLVED_ORIGIN, $shape->getUnknown()->getReasons());
			self::assertSame(Certainty::HAPPENS, $shape->getContainerPresence()['person']);
			self::assertSame(['title', 'name'], array_keys($shape->getContainers()['person']->getSlots()));
			self::assertSame(Certainty::HAPPENS, $shape->getSlots()['birthday']->getPresence());
			self::assertSame(Certainty::MAYBE, $shape->getSlots()['maiden_name']->getPresence());
		}

		self::assertSame(Certainty::HAPPENS, $agreement->getSlots()['has_birth_number']->getPresence());
		self::assertSame(
			'Nette\Forms\Controls\RadioList',
			$agreement->getSlots()['has_birth_number']->getControlClass(),
		);
		self::assertSame(Certainty::HAPPENS, $contract->getContainerPresence()['phone']);
		self::assertSame(
			'Nette\Forms\Controls\TextInput',
			$contract->getContainers()['phone']->getSlots()['number']->getControlClass(),
		);
	}

	private static function shapes(): TracedFormShapes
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
			[dirname(__DIR__, 2) . '/LatteForms/Fixtures/FactoryService', dirname(__DIR__, 3) . '/Doubles'],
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
