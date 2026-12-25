<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Form as BaseForm;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownInfo;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Declarations\HandedTypeDescriptions;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\StringType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function strtr;

final class HandedTypeDescriptionsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const SHAPE = Form::class . '{name: string}';

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/extension.neon'];
	}

	/**
	 * @dataProvider provideDeclarations
	 */
	public function testADeclaredVariableHasTheFieldsOfItsValue(string $declared, string $value, string $expected): void
	{
		$value = strtr($value, ['FORM' => self::form()]);

		self::assertSame($expected, self::shown(self::descriptions()->declared($declared, $value)));
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function provideDeclarations(): array
	{
		return [
			'the class' => [Form::class, 'FORM', self::SHAPE],
			'an ancestor' => [BaseForm::class, 'FORM', 'Nette\Forms\Form{name: string}'],
			'null declared' => [Form::class . '|null', 'FORM', self::SHAPE . '|null'],
			'null assigned' => [Form::class . '|null', 'FORM|null', self::SHAPE . '|null'],
			'another class' => [Control::class, 'FORM', Control::class],
			'one of two values refused' => [Form::class, 'FORM|' . Control::class, self::SHAPE],
			'a member no value matches' => [
				Form::class . '|' . Control::class,
				'FORM',
				Control::class . '|' . self::SHAPE,
			],
			'a value without fields' => [Form::class, Form::class, Form::class],
			'one of two values without fields' => [
				Form::class . '|' . Control::class,
				'FORM|' . Control::class,
				Control::class . '|' . Form::class,
			],
		];
	}

	public function testOnlyHandedTypesChange(): void
	{
		$descriptions = self::descriptions();

		self::assertSame('int', $descriptions->replaceable('int'));
		self::assertSame('int', $descriptions->ofRenderer('int', 'Panel'));
		self::assertSame(
			'array{form: ' . Form::class . '{name: string, …+unknown(unresolved_origin)}}',
			self::shown($descriptions->replaceable('array{form: ' . self::form() . '}')),
		);
	}

	public function testAReadableDescriptionNamesTheClass(): void
	{
		self::assertSame(
			'array{form: ' . Form::class . '|null}',
			HandedTypeDescriptions::readable('array{form: ' . self::form() . '|null}'),
		);
		self::assertSame('int', HandedTypeDescriptions::readable('int'));
	}

	private static function form(): string
	{
		return ScopeValueTyper::spell(new FormShapeType(Form::class, new FormShape(
			Form::class,
			['name' => new ComponentSlot('name', new StringType(), Certainty::HAPPENS, [])],
			[],
			[],
			new UnknownInfo(),
			[],
		)));
	}

	private static function shown(string $description): string
	{
		return self::getContainer()->getByType(TypeStringResolver::class)->resolve($description)
			->describe(VerbosityLevel::precise());
	}

	private static function descriptions(): HandedTypeDescriptions
	{
		return new HandedTypeDescriptions(self::getContainer()->getByType(TypeStringResolver::class));
	}

}
