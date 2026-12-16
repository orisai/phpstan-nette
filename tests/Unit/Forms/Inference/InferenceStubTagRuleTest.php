<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormsMethodTags;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag\InheritsStub;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag\VendorInput;
use function array_map;

/**
 * @extends InferenceRuleTest<TagOverrideRule>
 */
final class InferenceStubTagRuleTest extends InferenceRuleTest
{

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-stub-tag.neon'];
	}

	/** @return TagOverrideRule */
	protected function getRule(): Rule
	{
		$container = self::getContainer();

		return new TagOverrideRule([
			new FormsMethodTags(
				TestGuard::of($container),
				true,
				$container->getByType(ControlAnnotationValueTypeReader::class),
			),
		], $container->getService('orisai.nette.tagFiles'));
	}

	public function testATagWrittenOnlyInAStubIsInherited(): void
	{
		$reader = self::getContainer()->getByType(ControlAnnotationValueTypeReader::class);

		self::assertSame(
			ControlAnnotationValueTypeReader::MODIFIER_REQUIRED,
			$reader->modifierEffectForMethod(VendorInput::class, 'strict'),
		);
		self::assertSame(
			ControlAnnotationValueTypeReader::MODIFIER_REQUIRED,
			$reader->modifierEffectForMethod(InheritsStub::class, 'strict'),
		);
	}

	public function testAnOverrideIsCheckedAgainstATagWrittenOnlyInAStub(): void
	{
		$namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag\\';
		$this->analyse(array_map(
			static fn (string $name): string => __DIR__ . '/Fixtures/Rule/StubTag/' . $name . '.php',
			['LoosensStub', 'InheritsStub', 'ConflictsWithStubs'],
		), [
			[
				$namespace . 'ConflictsWithStubs::strict() inherits @orisai-nette-form-modifier required from ' . $namespace
					. 'VendorInput::strict() and @orisai-nette-form-modifier nullable from ' . $namespace
					. 'VendorLoose::strict(); declare one compatible with both.',
				8,
			],
			[
				'@orisai-nette-form-modifier nullable of ' . $namespace . 'LoosensStub::strict() is incompatible with'
					. ' @orisai-nette-form-modifier required of ' . $namespace . 'VendorInput::strict(): a caller of the'
					. ' overridden method reads a value, never null.',
				9,
				'A caller holding the overridden method\'s class relies on its tag: an override may narrow the read type'
					. ' it leaves the control.',
			],
		]);
	}

}
