<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ReplicatorShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\HandedForm;
use OriPhpstan\Nette\Support\HandedType;
use OriPhpstan\Nette\Support\HandedUnion;
use PHPStan\Analyser\NameScope;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_diff;
use function base64_encode;
use function serialize;

final class HandedFormTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** What only the PHP code building or reading the form uses, as TypeCanonicalizer leaves out too. */
	private const NOT_WRITTEN = ['originNodeIds', 'contributingNodeIds', 'beforeScopes'];

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::getContainer();
	}

	public function testEveryFieldIsReadBackAsWritten(): void
	{
		$shape = self::fullShape();
		self::assertEveryFieldIsSet($shape, FormShape::empty());
		self::assertEveryFieldIsSet(
			$shape->getSlots()['a'],
			new ComponentSlot('', new StringType(), Certainty::HAPPENS, []),
		);

		$form = (new FormShapeType(Form::class, $shape, true))->writtenAs("\$this['edit']")->ofRenderer('Panel');
		$read = self::read($form->spelled()->describe(VerbosityLevel::precise()));

		self::assertInstanceOf(FormShapeType::class, $read);
		self::assertSame('Panel', $read->getRenderer());
		self::assertSame("\$this['edit']", $read->getExpression());
		self::assertTrue($read->isValidated());
		self::assertTrue($form->equals($read));
		self::assertSame(self::written($form), self::written($read));
	}

	public function testAFormReadAtOnePointIsHandedOverByItsClass(): void
	{
		$form = new FormShapeType(Form::class, self::fullShape(), false, true);

		self::assertSame(Form::class, $form->spelled()->describe(VerbosityLevel::precise()));
	}

	public function testAFormKnownByItsClassAloneStandsBesideAHandedOne(): void
	{
		$form = new FormShapeType(Form::class, self::fullShape());
		$plain = new ObjectType(Form::class);

		foreach ([[$form, $plain], [$plain, $form]] as $types) {
			$union = HandedUnion::of($types);
			self::assertInstanceOf(UnionType::class, $union);
			self::assertCount(2, $union->getTypes());
		}

		self::assertSame($plain, HandedUnion::of([$plain]));
		self::assertSame(
			Form::class . '|string',
			HandedUnion::of([$form, new StringType()])->describe(VerbosityLevel::typeOnly()),
		);
	}

	/**
	 * @dataProvider provideOthers
	 */
	public function testAnotherTypeIsNotRead(string $written): void
	{
		self::assertNull(self::read($written));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideOthers(): array
	{
		return [
			'a class' => [Form::class],
			'another generic' => ["array<int, '1'>"],
			'no text' => [HandedType::class . '<int, string>'],
			'not written by a form' => [HandedType::class . "<int, '%'>"],
			'another format' => [HandedType::class . "<int, '" . base64_encode(serialize([0])) . "'>"],
		];
	}

	private static function read(string $written): ?Type
	{
		$config = new ParserConfig([]);
		$parser = new TypeParser($config, new ConstExprParser($config));

		return (new HandedForm())->resolve(
			$parser->parse(new TokenIterator((new Lexer($config))->tokenize($written))),
			new NameScope(null, []),
		);
	}

	private static function written(FormShapeType $form): string
	{
		return $form->spelled()->describe(VerbosityLevel::precise());
	}

	/**
	 * A field left at its default could be lost unseen.
	 */
	private static function assertEveryFieldIsSet(object $object, object $default): void
	{
		$same = [];
		foreach ((new ReflectionClass($object))->getProperties() as $property) {
			$property->setAccessible(true);
			if (!$property->isStatic() && $property->getValue($object) === $property->getValue($default)) {
				$same[] = $property->getName();
			}
		}

		self::assertSame([], array_diff($same, self::NOT_WRITTEN));
	}

	private static function fullShape(): FormShape
	{
		$slot = (new ComponentSlot(
			'a',
			new IntegerType(),
			Certainty::MAYBE,
			[],
			TextInput::class,
			true,
			'spec',
			true,
			true,
			Certainty::MAYBE,
			new StringType(),
		))->withScopedOutBySet([
			'send@3' => new ScopedSubmitter('send', ['send'], TextInput::class, Certainty::NEVER, true, 3, true),
		])->withEmptyFilled(true);
		$inner = new FormShape(
			Container::class,
			['b' => new ComponentSlot('b', new StringType(), Certainty::HAPPENS, [])],
			[],
			[],
			new UnknownInfo(),
			[],
		);

		return new FormShape(
			Form::class,
			['a' => $slot],
			['c' => $inner],
			['r' => new ReplicatorShape($inner, FormShape::empty(Container::class))],
			(new UnknownInfo())->withReason(UnknownReason::DYNAMIC_NAME),
			[],
			['c' => Certainty::MAYBE],
			['r' => Certainty::MAYBE],
			['d' => Container::class],
			['d' => Certainty::MAYBE],
			[null, 'Data'],
			['o' => true],
			new ObjectType('Renderer'),
		);
	}

}
