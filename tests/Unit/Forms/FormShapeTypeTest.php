<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class FormShapeTypeTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::getContainer();
	}

	private function type(string $class, FormShape $shape): FormShapeType
	{
		return new FormShapeType($class, $shape);
	}

	private function shape(string $class): FormShape
	{
		return new FormShape(
			$class,
			['a' => new ComponentSlot('a', new StringType(), Certainty::HAPPENS, [])],
			[],
			[],
			new UnknownInfo(),
			[],
		);
	}

	public function testDescribeHasClassPrefixAndBody(): void
	{
		$t = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);
		self::assertSame(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{a: string}',
			$t->describe(VerbosityLevel::precise()),
		);
	}

	public function testStrictlyAdditive(): void
	{
		$t = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);
		$plain = new ObjectType('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm');
		self::assertTrue($plain->isSuperTypeOf($t)->yes());
		self::assertTrue($plain->accepts($t, true)->yes());
	}

	public function testEqualsIsShapeSensitive(): void
	{
		$a = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);
		$b = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);
		$c = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			FormShape::empty('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);
		self::assertTrue($a->equals($b));
		self::assertFalse($a->equals($c));
		self::assertFalse($a->equals(new ObjectType('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm')));
	}

	/** Two shapes differing only in a replicator's own children are not equal, so a union does not collapse them. */
	public function testEqualsIsSensitiveToReplicatorOwnChildren(): void
	{
		$class = 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm';
		$inner = FormShape::empty();

		$withoutOwnChild = $this->type(
			$class,
			new FormShape(
				$class,
				[],
				[],
				['rep' => new ReplicatorShape($inner, FormShape::empty())],
				new UnknownInfo(),
				[],
			),
		);
		$withOwnChild = $this->type(
			$class,
			new FormShape(
				$class,
				[],
				[],
				[
					'rep' => new ReplicatorShape(
						$inner,
						new FormShape(
							null,
							['addNode' => new ComponentSlot('addNode', new StringType(), Certainty::HAPPENS, [])],
							[],
							[],
							new UnknownInfo(),
							[],
						),
					),
				],
				new UnknownInfo(),
				[],
			),
		);

		self::assertFalse($withoutOwnChild->equals($withOwnChild));
	}

	public function testHasOffsetValueTypeYesForKnownSlot(): void
	{
		$t = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);

		self::assertTrue($t->hasOffsetValueType(new ConstantStringType('a'))->yes());
	}

	/** A componentTypes-only entry does not answer Yes from hasOffsetValueType(): it has no presence axis. */
	public function testHasOffsetValueTypeNotYesForComponentTypesOnlyEntry(): void
	{
		$class = 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm';
		$shape = new FormShape(
			$class,
			[],
			[],
			[],
			new UnknownInfo(),
			[],
			[],
			[],
			['save' => CustomSendButton::class],
		);
		$t = $this->type($class, $shape);

		$result = $t->hasOffsetValueType(new ConstantStringType('save'));
		self::assertFalse($result->yes());
		self::assertFalse($result->no());
	}

	/**
	 * A separator path into a replicator's own child answers Yes, as Nette's Container::getComponent() splits the name
	 * and descends.
	 */
	public function testHasOffsetValueTypeYesForSeparatorPathIntoReplicatorOwnChild(): void
	{
		$class = 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm';
		$own = new FormShape(
			null,
			['addNode' => new ComponentSlot('addNode', new StringType(), Certainty::HAPPENS, [])],
			[],
			[],
			new UnknownInfo(),
			[],
		);
		$rep = new ReplicatorShape(FormShape::empty(), $own);
		$shape = new FormShape($class, [], [], ['rep' => $rep], new UnknownInfo(), []);
		$t = $this->type($class, $shape);

		self::assertTrue($t->hasOffsetValueType(new ConstantStringType('rep-addNode'))->yes());
	}

	/** A slot present on some paths only does not answer Yes, so a coalesce or isset of it stays nullable. */
	public function testHasOffsetValueTypeNotYesForOnlyMaybePresentSlot(): void
	{
		$class = 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm';
		$shape = new FormShape(
			$class,
			['a' => new ComponentSlot('a', new StringType(), Certainty::MAYBE, [])],
			[],
			[],
			new UnknownInfo(),
			[],
		);
		$t = $this->type($class, $shape);

		$result = $t->hasOffsetValueType(new ConstantStringType('a'));
		self::assertFalse($result->yes());
		self::assertFalse($result->no());
	}

	/**
	 * A closed shape answers an absent name as the wrapped class does, never No, so the core does not report it beside
	 * the rule.
	 */
	public function testHasOffsetValueTypeNeverNoForUnknownName(): void
	{
		$t = $this->type(
			'Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm',
			$this->shape('Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm'),
		);

		$result = $t->hasOffsetValueType(new ConstantStringType('nope'));
		self::assertFalse($result->no());
	}

}
