<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormWriteAccessRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * Writes in a method that is not private, given the form its class's calls on `$this` hand it.
 *
 * @extends InferenceRuleTest<FormWriteAccessRule>
 */
final class InferenceHandedFormWriteRuleTest extends InferenceRuleTest
{

	/** @return FormWriteAccessRule */
	protected function getRule(): Rule
	{
		return new FormWriteAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(TypeStringResolver::class),
			self::createReflectionProvider(),
			self::getContainer()->getByType(ContainerModel::class),
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
	}

	public function testAPublicMethodHandedTheFormByItsClass(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/HelperParamDefaults.php'], [
			[
				"Form field 'house_number' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.",
				29,
				'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.',
			],
		]);
	}

}
