<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Rule\FormTypeTagRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function array_map;

/**
 * @extends InferenceRuleTest<FormTypeTagRule>
 */
final class InferenceFormTypeTagRuleTest extends InferenceRuleTest
{

	private const Namespace = 'Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TypeTag\\';

	private const NoBound = 'of names no bound; the grammar is @orisai-nette-form-read-type <type> [of <bound>].';

	/** @return FormTypeTagRule */
	protected function getRule(): Rule
	{
		return new FormTypeTagRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
	}

	public function testAMalformedBoundIsReportedWhereWritten(): void
	{
		$this->analyse(
			array_map(
				static fn (string $name): string => __DIR__ . '/Fixtures/Rule/TypeTag/' . $name . '.php',
				['BoundMissing', 'BoundMissingInline', 'BoundUnknown', 'OutsideBound', 'WriteOutsideBound', 'NoType', 'Bounded'],
			),
			[
				['Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'BoundMissingInline: ' . self::NoBound, 6],
				[
					'@orisai-nette-form-read-type on ' . self::Namespace . 'OutsideBound declares int, outside its own bound'
						. ' string.',
					8,
				],
				['Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'BoundMissing: ' . self::NoBound, 8],
				[
					'Malformed @orisai-nette-form-read-type on ' . self::Namespace . 'NoType: array<int is no type; the'
						. ' grammar is @orisai-nette-form-read-type <type> [of <bound>].',
					8,
				],
				[
					'The bound of @orisai-nette-form-read-type on ' . self::Namespace . 'BoundUnknown names class App\Nope,'
						. ' which does not exist; write it as a fully qualified name.',
					8,
				],
				[
					'@orisai-nette-form-write-type on ' . self::Namespace . 'WriteOutsideBound declares int|string, outside'
						. ' its own bound int.',
					9,
				],
			],
		);
	}

}
