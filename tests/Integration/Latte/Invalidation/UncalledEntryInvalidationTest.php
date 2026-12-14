<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sort;
use function str_replace;

// In a closed project a public method of a class without a lifecycle renders only where a call may enter it
// (Callers\PossibleCallers): a call added, moved to a receiver of an unrelated final class, to an `object` one and
// deleted each settles a warm run on what a cold one reports, re-analysing the caller, the renderer and its
// template where the method's callers change; a line shift in a caller re-analyses the caller only.
final class UncalledEntryInvalidationTest extends LatteInvalidationMatrixCase
{

	// The corpus's own finding in a closed project, which no subclass may override.
	private const CORPUS = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never returns null so it can be removed from the return type.';

	private const UNDEFINED = 'shown.latte:1 :: variable.undefined :: Undefined variable: $z';

	private const CONSTRUCTOR = 'ScratchShown.php:8 :: shipmonk.deadMethod :: Unused ScratchShown::__construct';

	private const SHOWN = 'ScratchShown.php:13 :: shipmonk.deadMethod :: Unused ScratchShown::show';

	private const OTHER = 'ScratchOther.php:6 :: shipmonk.deadMethod :: Unused ScratchOther::show';

	private const ORPHAN = [
		'shown.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path reaches this template file.',
		'shown.latte:1 :: variable.undefined :: Undefined variable: $a',
		self::UNDEFINED,
	];

	public function testACallAddedMovedAndDeleted(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'uncalled-entry-callers',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scratch-caller.php',
						self::caller('ScratchShown $shown'),
					),
					'expect' => self::expect([self::UNDEFINED, self::OTHER]),
					'reanalysed' => ['ScratchShown.php', 'scratch-caller.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scratch-caller.php',
						str_replace("{\n", "{\n\n\n", self::caller('ScratchShown $shown')),
					),
					'expect' => self::expect([self::UNDEFINED, self::OTHER]),
					'reanalysed' => ['scratch-caller.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scratch-caller.php',
						self::caller('ScratchOther $shown'),
					),
					'expect' => self::expect([...self::ORPHAN, self::SHOWN]),
					'reanalysed' => ['ScratchShown.php', 'scratch-caller.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scratch-caller.php',
						self::caller('object $shown'),
					),
					'expect' => self::expect([
						self::UNDEFINED,
						'scratch-caller.php:5 :: method.notFound :: Call to an undefined method object::show().',
					]),
					'reanalysed' => ['ScratchShown.php', 'scratch-caller.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('scratch-caller.php'),
					'expect' => self::expect([...self::ORPHAN, self::SHOWN, self::OTHER]),
					'reanalysed' => ['ScratchShown.php', 'shown.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchShown.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchShown
{

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	public function show(): void
	{
		$t = $this->templateFactory->createTemplate();
		$t->a = 1;
		$t->setFile(__DIR__ . '/shown.latte');
		$t->render();
	}

}

PHP);
				$scenario->write('ScratchOther.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchOther
{

	public function show(): void
	{
	}

}

PHP);
				$scenario->write('shown.latte', "{\$a}{\$z}\n");
			},
			self::expect([...self::ORPHAN, self::SHOWN, self::OTHER]),
		);
	}

	/**
	 * @param list<string> $findings
	 * @return list<string>
	 */
	private static function expect(array $findings): array
	{
		$expected = [self::CORPUS, self::CONSTRUCTOR, ...$findings];
		sort($expected);

		return $expected;
	}

	private static function caller(string $parameter): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

function scratchCall($parameter): void
{
	\$shown->show();
}

PHP;
	}

}
