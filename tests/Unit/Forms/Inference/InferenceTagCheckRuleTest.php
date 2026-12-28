<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormValueTypeCatalog;
use OriPhpstan\Nette\Forms\Rule\FormTagChecks;
use OriPhpstan\Nette\Latte\Rule\LatteTagChecks;
use OriPhpstan\Nette\Support\Tag\TagCheck;
use OriPhpstan\Nette\Support\Tag\TagCheckRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Catalog\ColorCatalog;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\CheckedCatalog;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\CheckedParentCatalog;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\BrokenCatalog;
use function array_map;
use function assert;

/**
 * @extends InferenceRuleTest<TagCheckRule>
 */
final class InferenceTagCheckRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\\';

	private const Checked = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck\\';

	private const OtherClass = self::Namespace . 'OnOtherClass is no Nette\Forms\Control';

	private const Member = 'it is read on a control class and an interface, not on a member or a function';

	private bool $enabled = true;

	private static function misplaced(string $tag, string $reason): string
	{
		return '@orisai-nette-form-' . $tag . ' has no effect: ' . $reason . '.';
	}

	/** @return TagCheckRule */
	protected function getRule(): Rule
	{
		$container = self::getContainer();

		return new TagCheckRule(new TagCheck([
			new FormTagChecks(
				TestGuard::of($container),
				$this->enabled,
				new ControlAnnotationValueTypeReader(
					self::createReflectionProvider(),
					$container->getByType(TypeStringResolver::class),
					$container->getService('orisai.nette.tagFiles'),
					[ColorCatalog::class, '\\' . BrokenCatalog::class, CheckedCatalog::class],
				),
				$container->getService('orisai.trace.finality'),
			),
			new LatteTagChecks($this->enabled, $container->getService('latteGenericRenders')),
		]));
	}

	public function testATagIsReadOnAControlClassAndAnInterface(): void
	{
		$this->analyse(self::files(['Bounded', 'OnInterface']), []);
	}

	public function testATagOutsideAControlClassIsReported(): void
	{
		$this->analyse(self::files(['OnOtherClass', 'OnTrait', 'OnMembers', 'on-function', 'OpenWithoutChoice']), [
			[self::misplaced('read-type', self::Member), 6],
			[
				self::misplaced(
					'choice-open',
					self::Namespace . 'OpenWithoutChoice has no valid @orisai-nette-form-choice, own or inherited',
				),
				8,
			],
			[self::misplaced('read-type', 'a class does not inherit it from the trait OnTrait'), 8],
			[self::misplaced('choice', self::OtherClass), 11],
			[self::misplaced('choice-open', self::OtherClass), 11],
			[self::misplaced('read-type', self::OtherClass), 11],
			[self::misplaced('write-type', self::OtherClass), 11],
			[self::misplaced('read-type', self::Member), 12],
			[self::misplaced('write-type', self::Member), 15],
			[
				self::misplaced(
					'read-type',
					'it is read on a control class, an interface and a method of a catalog listed in forms.catalogs, and this'
						. ' is another method',
				),
				18,
			],
			[self::misplaced('choice', self::Member), 23],
		]);
	}

	public function testATagWrittenTwiceIsReported(): void
	{
		$this->analyse(self::files(['Twice']), [
			[
				'@orisai-nette-form-read-type is written 2 times in one docblock; only the first is in effect.',
				11,
			],
		]);
	}

	public function testAReadTypeIsReadOnAMethodOfACatalog(): void
	{
		$this->analyse(self::filesOf([FormValueTypeCatalog::class, ColorCatalog::class]), [
			[
				self::misplaced(
					'read-type',
					'Nette\Forms\Container declares no method addRgbColor() adding a component',
				),
				9,
			],
		]);
	}

	public function testATagOfACatalogMethodIsChecked(): void
	{
		$this->analyse(self::filesOf([BrokenCatalog::class]), [
			[
				'Malformed @orisai-nette-form-read-type on ' . BrokenCatalog::class . '::addButton(): array<int is no type;'
					. ' the grammar is @orisai-nette-form-read-type <type> [of <bound>].',
				9,
			],
			[self::misplaced('write-type', self::Member), 12],
		]);
	}

	/**
	 * @param list<array{0: string, 1: int, 2?: string}> $expected
	 *
	 * @dataProvider provideFixtures
	 */
	public function testATagIsCheckedWhereWritten(string $fixture, array $expected): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/TagCheck/' . $fixture . '.php'], $expected);
	}

	/**
	 * @return iterable<string, array{string, list<array{0: string, 1: int, 2?: string}>}>
	 */
	public static function provideFixtures(): iterable
	{
		yield 'the methods of a control' => [
			'CheckedInput',
			[
				[
					'Malformed @orisai-nette-form-modifier on ' . self::Checked . 'CheckedInput::bogus(): bogus is neither nullable nor required; the grammar is @orisai-nette-form-modifier nullable|required.',
					25,
				],
				[
					'Malformed @orisai-nette-form-modifier on ' . self::Checked . 'CheckedInput::unnamed(): an empty operand is neither nullable nor required; the grammar is @orisai-nette-form-modifier nullable|required.',
					30,
				],
				[
					'@orisai-nette-form-modifier is written 2 times in one docblock; only the first is in effect.',
					38,
				],
				[
					'A type of @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode() names class App\Nope, which does not exist; write it as a fully qualified name.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): App\Nope::Mode is no string constant of an existing class; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): ' . self::Checked . 'CheckedInput::Nope is no string constant of an existing class; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): ' . self::Checked . 'CheckedInput::Number is no string constant of an existing class; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): argument a is given a type twice; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): array<int is no type; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setBrokenMode(): noPair is no <key>=<type>; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					53,
				],
				[
					'Malformed @orisai-nette-form-read-by-arg on ' . self::Checked . 'CheckedInput::setNoMode(): an empty operand is no <key>=<type>; the grammar is @orisai-nette-form-read-by-arg <key>=<type>; *=<type>.',
					58,
				],
				[
					'@orisai-nette-form-disabler has no effect: ' . self::Checked . 'CheckedInput is no Nette\ComponentModel\IContainer.',
					63,
				],
				[
					'@orisai-nette-form-rule-cast has no effect: it is read on a method of a catalog listed in forms.catalogs, and this is another method.',
					68,
				],
				[
					'@orisai-nette-form-write-spec has no effect: it is read on a method of a catalog listed in forms.catalogs, and this is another method.',
					73,
				],
				[
					'@orisai-nette-form-wizard has no effect: it is read on a class.',
					78,
				],
				[
					'@orisai-nette-form-replicator has no effect: ' . self::Checked . 'CheckedInput is no Nette\Forms\Container.',
					83,
				],
			],
		];

		yield 'the methods of a container' => [
			'CheckedContainer',
			[
				[
					'Malformed @orisai-nette-form-replicator on ' . self::Checked . 'CheckedContainer::addByName(): $factory is no argument position; the grammar is @orisai-nette-form-replicator <factoryArgument> [ContainerClass].',
					31,
				],
				[
					'@orisai-nette-form-replicator on ' . self::Checked . 'CheckedContainer::addBeyond() names argument 2, which the method does not declare; the first one is 0.',
					37,
				],
				[
					'@orisai-nette-form-replicator on ' . self::Checked . 'CheckedContainer::addNoClass() names no container class, and the method declares no return type naming one.',
					43,
				],
				[
					'@orisai-nette-form-replicator on ' . self::Checked . 'CheckedContainer::addUnknown() names class App\Nope, which does not exist; write it as a fully qualified name.',
					48,
				],
				[
					'@orisai-nette-form-replicator on ' . self::Checked . 'CheckedContainer::addInvalid() names class DateTimeImmutable, which is no Nette\Forms\Container.',
					53,
				],
				[
					'@orisai-nette-form-modifier has no effect: ' . self::Checked . 'CheckedContainer is no Nette\Forms\Control.',
					63,
				],
				[
					'@orisai-nette-form-read-by-arg has no effect: ' . self::Checked . 'CheckedContainer is no Nette\Forms\Control.',
					68,
				],
			],
		];

		yield 'replicator classes' => [
			'rows',
			[
				[
					'Malformed @orisai-nette-form-replicator on ' . self::Checked . 'NoPositionRows: first is no argument position; the grammar is @orisai-nette-form-replicator <factoryArgument> [ContainerClass].',
					13,
				],
				[
					'@orisai-nette-form-replicator on ' . self::Checked . 'UnknownRows names class App\Nope, which does not exist; write it as a fully qualified name.',
					18,
				],
				[
					'@orisai-nette-form-replicator is written 2 times in one docblock; only the first is in effect.',
					26,
				],
				[
					'@orisai-nette-form-replicator has no effect: ' . self::Checked . 'PlainRows is no Nette\Forms\Container.',
					31,
				],
			],
		];

		yield 'wizards' => [
			'wizards',
			[
				[
					'@orisai-nette-form-wizard has no effect: ' . self::Checked . 'NoStepWizard has no method createPage1() creating the first step.',
					16,
				],
				[
					'@orisai-nette-form-wizard has no effect: a class does not inherit it from the trait WizardTrait.',
					36,
				],
			],
		];

		yield 'an interface' => [
			'CheckedInterface',
			[
				[
					'@orisai-nette-form-rule-cast has no effect: it is read on a method of a catalog listed in forms.catalogs, and this is another method.',
					21,
				],
				[
					'Malformed @orisai-nette-form-modifier on ' . self::Checked . 'CheckedInterface::bogus(): bogus is neither nullable nor required; the grammar is @orisai-nette-form-modifier nullable|required.',
					24,
				],
			],
		];

		yield 'no class or method read' => [
			'elsewhere',
			[
				[
					'Unknown PHPDoc tag @orisai-nette-form-modifer.',
					6,
					'Did you mean @orisai-nette-form-modifier?',
				],
				[
					'@orisai-nette-form-adds has no effect: it is read on a method.',
					11,
				],
				[
					'@orisai-nette-form-write-spec has no effect: it is read on a method of a catalog listed in forms.catalogs.',
					11,
				],
				[
					'@orisai-nette-latte-generic-render has no effect: it is read on a method.',
					11,
				],
				[
					'@orisai-nette-form-adds has no effect: it is read on a method.',
					15,
				],
				[
					'@orisai-nette-form-modifier has no effect: it is read on a method of a control.',
					18,
				],
				[
					'@orisai-nette-form-read-type has no effect: it is read on a control class and an interface, not on a member or a function.',
					21,
				],
				[
					'@orisai-nette-form-disabler has no effect: it is read on a method of a container.',
					25,
				],
				[
					'Unknown PHPDoc tag @orisai-nette-something-entirely-different.',
					27,
				],
				[
					'@orisai-nette-form-adds has no effect: it is read on a method.',
					40,
				],
				[
					'@orisai-nette-latte-generic-render has no effect: it is read on a method.',
					45,
				],
				[
					'@orisai-nette-form-adds has no effect: it is read on a method.',
					49,
				],
			],
		];
	}

	public function testTheTagsOfACatalogAreChecked(): void
	{
		$this->analyse(self::filesOf([CheckedCatalog::class, CheckedParentCatalog::class]), [
			[
				'Malformed @orisai-nette-form-rule-cast on ' . CheckedCatalog::class . '::castWithoutSpec(): it names no rule, read type and write spec; the grammar is @orisai-nette-form-rule-cast <rule> <readType> <writeSpec>.',
				12,
			],
			[
				'Malformed @orisai-nette-form-rule-cast on ' . CheckedCatalog::class . '::castMalformed(): array<int is no type; the grammar is @orisai-nette-form-rule-cast <rule> <readType> <writeSpec>.',
				15,
			],
			[
				'Malformed @orisai-nette-form-rule-cast on ' . CheckedCatalog::class . '::castMalformed(): nope is no write spec; the grammar is @orisai-nette-form-rule-cast <rule> <readType> <writeSpec>.',
				15,
			],
			[
				'A type of @orisai-nette-form-rule-cast on ' . CheckedCatalog::class . '::castUnknown() names class App\Nope, which does not exist; write it as a fully qualified name.',
				18,
			],
			[
				'Malformed @orisai-nette-form-rule-cast on ' . CheckedCatalog::class . '::castUnknown(): array<int is no type; the grammar is @orisai-nette-form-rule-cast <rule> <readType> <writeSpec>.',
				18,
			],
			[
				'Malformed @orisai-nette-form-write-spec on ' . CheckedCatalog::class . '::addSubmit(): nope is no write spec; the grammar is @orisai-nette-form-write-spec <spec>.',
				30,
			],
			[
				'@orisai-nette-form-write-spec has no effect: ' . CheckedCatalog::class . '::addImage() has no @orisai-nette-form-read-type.',
				33,
			],
			[
				'@orisai-nette-form-read-type has no effect: Nette\Forms\Container declares no method addUndeclared() adding a component.',
				39,
			],
			[
				'@orisai-nette-form-write-spec has no effect: Nette\Forms\Container declares no method addUndeclared() adding a component.',
				39,
			],
			[
				'@orisai-nette-form-replicator on ' . CheckedCatalog::class . '::addUnnamedMultiplier() names no container class.',
				45,
			],
			[
				'@orisai-nette-form-modifier has no effect: it is not read in a catalog.',
				51,
			],
			[
				'@orisai-nette-form-disabler has no effect: it is not read in a catalog.',
				54,
			],
			[
				'@orisai-nette-form-adds has no effect: it is not read in a catalog.',
				57,
			],
		]);
	}

	public function testOnlyAnUnknownNameIsReportedWhereTheAreasAreOff(): void
	{
		$this->enabled = false;
		$this->analyse([__DIR__ . '/Fixtures/Rule/TagCheck/CheckedInput.php'], []);
		$this->analyse([__DIR__ . '/Fixtures/Rule/TagCheck/elsewhere.php'], [
			['Unknown PHPDoc tag @orisai-nette-form-modifer.', 6, 'Did you mean @orisai-nette-form-modifier?'],
			['Unknown PHPDoc tag @orisai-nette-something-entirely-different.', 27],
		]);
	}

	/**
	 * @param list<class-string> $classes
	 * @return list<string>
	 */
	private static function filesOf(array $classes): array
	{
		$files = [];
		foreach ($classes as $class) {
			$file = (new ReflectionClass($class))->getFileName();
			assert($file !== false);
			$files[] = $file;
		}

		return $files;
	}

	/**
	 * @param list<string> $names
	 * @return list<string>
	 */
	private static function files(array $names): array
	{
		return array_map(
			static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TypeTag/' . $name . '.php',
			$names,
		);
	}

}
