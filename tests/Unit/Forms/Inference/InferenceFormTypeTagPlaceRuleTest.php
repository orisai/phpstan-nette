<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormValueTypeCatalog;
use OriPhpstan\Nette\Forms\Rule\FormTypeTagPlaceRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Catalog\ColorCatalog;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\BrokenCatalog;
use function array_map;
use function assert;

/**
 * @extends InferenceRuleTest<FormTypeTagPlaceRule>
 */
final class InferenceFormTypeTagPlaceRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\\';

	private const OtherClass = self::Namespace . 'OnOtherClass is no Nette\Forms\Control';

	private const Member = 'it is read on a control class and an interface, not on a member or a function';

	private static function misplaced(string $tag, string $reason): string
	{
		return '@orisai-nette-form-' . $tag . ' has no effect: ' . $reason . '.';
	}

	/** @return FormTypeTagPlaceRule */
	protected function getRule(): Rule
	{
		return new FormTypeTagPlaceRule(
			TestGuard::of(self::getContainer()),
			true,
			new ControlAnnotationValueTypeReader(
				self::createReflectionProvider(),
				self::getContainer()->getByType(TypeStringResolver::class),
				self::getContainer()->getService('orisai.nette.tagFiles'),
				[ColorCatalog::class, '\\' . BrokenCatalog::class],
			),
		);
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
		$this->analyse(self::filesOf([FormValueTypeCatalog::class, ColorCatalog::class]), []);
	}

	public function testATagOfACatalogMethodIsChecked(): void
	{
		$this->analyse(self::filesOf([BrokenCatalog::class]), [
			[
				'Malformed @orisai-nette-form-read-type on ' . BrokenCatalog::class . '::addNoType(): array<int is no type;'
					. ' the grammar is @orisai-nette-form-read-type <type> [of <bound>].',
				9,
			],
			[self::misplaced('write-type', self::Member), 12],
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
