<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\StringType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * The union of a closed shape's immediate children is refused where one child has no class to type it by.
 */
final class ContainerModelImmediateChildrenTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../Inference/phpstan-test.neon'];
	}

	public function testEveryChildTyped(): void
	{
		$children = $this->model()->immediateChildrenOf(self::shape(
			['a' => self::slot(TextInput::class)],
			['box' => FormShape::empty(FormContainer::class)],
			['rows' => new ReplicatorShape(FormShape::empty(FormContainer::class), FormShape::empty())],
			['rows' => CustomRepeaterContainer::class],
		));

		self::assertNotNull($children);
		self::assertSame(
			'Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{}',
			$children->describe(VerbosityLevel::precise()),
		);
	}

	public function testSlotWithoutControlClass(): void
	{
		self::assertNull($this->model()->immediateChildrenOf(self::shape(['a' => self::slot(null)], [], [], [])));
	}

	public function testContainerWithoutClass(): void
	{
		self::assertNull($this->model()->immediateChildrenOf(self::shape([], ['box' => FormShape::empty()], [], [])));
	}

	public function testReplicatorWithoutRecordedClass(): void
	{
		$rows = new ReplicatorShape(FormShape::empty(FormContainer::class), FormShape::empty());

		self::assertNull($this->model()->immediateChildrenOf(self::shape([], [], ['rows' => $rows], [])));
	}

	private function model(): ContainerModel
	{
		return self::getContainer()->getByType(ContainerModel::class);
	}

	private static function slot(?string $controlClass): ComponentSlot
	{
		return new ComponentSlot('a', new StringType(), Certainty::HAPPENS, [], $controlClass);
	}

	/**
	 * @param array<string, ComponentSlot> $slots
	 * @param array<string, FormShape> $containers
	 * @param array<string, ReplicatorShape> $replicators
	 * @param array<string, string> $componentTypes
	 */
	private static function shape(array $slots, array $containers, array $replicators, array $componentTypes): FormShape
	{
		return new FormShape(
			AppForm::class,
			$slots,
			$containers,
			$replicators,
			new UnknownInfo(),
			[],
			[],
			[],
			$componentTypes,
		);
	}

}
