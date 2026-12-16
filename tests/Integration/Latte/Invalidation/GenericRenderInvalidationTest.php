<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sort;
use function str_replace;

/**
 * The files re-analysed when a method rendering what its callers pass gains or loses its annotation, and when a caller
 * moves or assigns what the template reads.
 */
final class GenericRenderInvalidationTest extends LatteInvalidationMatrixCase
{

	private const POSSIBLY = 'shown.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $a might not be'
		. ' defined. | Its renderer ScratchShow renders a template the trace does not see created in ScratchShow::show(), so'
		. ' the variables of this template are not known completely.';

	private const ASSIGNED = 'shown.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $a might not be'
		. ' defined. | It is assigned when ScratchCaller::render() renders this template, but not when ScratchShow::show()'
		. ' does.';

	private const BASE_UNUSED = 'ScratchBase.php:7 :: shipmonk.deadMethod :: Unused ScratchBase::show';

	public function testAnAnnotationAddedACallerMovedAndAssigning(): void
	{
		$this->assertScenario(
			'generic-render',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchShow.php',
						self::show(true),
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::expect(
						[self::POSSIBLY, self::atCaller($scenario, 9)],
					),
					'reanalysed' => ['ScratchCaller.php', 'ScratchShow.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchCaller.php',
						str_replace("{\n", "{\n\n\n", self::caller(false)),
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::expect(
						[self::POSSIBLY, self::atCaller($scenario, 13)],
					),
					'reanalysed' => ['ScratchCaller.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchCaller.php',
						self::caller(true),
					),
					'expect' => self::expect([self::ASSIGNED]),
					'reanalysed' => ['ScratchCaller.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchCaller.php',
						self::caller(false),
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::expect(
						[self::POSSIBLY, self::atCaller($scenario, 9)],
					),
					'reanalysed' => ['ScratchCaller.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchShow.php',
						self::show(false),
					),
					'expect' => self::expect([self::POSSIBLY]),
					'reanalysed' => ['ScratchCaller.php', 'ScratchShow.php', 'shown.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchShow.php', self::show(false));
				$scenario->write('ScratchCaller.php', self::caller(false));
				$scenario->write('shown.latte', "{\$a}\n");
			},
			self::expect([self::POSSIBLY]),
		);
	}

	public function testAnAnnotationInheritedFromAParentMethod(): void
	{
		$this->assertScenario(
			'generic-render',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBase.php',
						self::base(true),
					),
					'expect' => static fn (InvalidationScenario $scenario): array => self::expect(
						[self::BASE_UNUSED, self::POSSIBLY, self::atCaller($scenario, 9)],
					),
					'reanalysed' => ['ScratchBase.php', 'ScratchCaller.php', 'ScratchShow.php', 'shown.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBase.php',
						self::base(false),
					),
					'expect' => self::expect([self::BASE_UNUSED, self::POSSIBLY]),
					'reanalysed' => ['ScratchBase.php', 'ScratchCaller.php', 'ScratchShow.php', 'shown.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchBase.php', self::base(false));
				$scenario->write('ScratchShow.php', self::show(false, 'extends ScratchBase'));
				$scenario->write('ScratchCaller.php', self::caller(false));
				$scenario->write('shown.latte', "{\$a}\n");
			},
			self::expect([self::BASE_UNUSED, self::POSSIBLY]),
		);
	}

	/**
	 * @param list<string> $findings
	 * @return list<string>
	 */
	private static function expect(array $findings): array
	{
		sort($findings);

		return $findings;
	}

	private static function atCaller(InvalidationScenario $scenario, int $line): string
	{
		return 'ScratchCaller.php:' . $line . ' :: orisai.nette.latte.callerUndefinedVariable :: Variable $a is not defined'
			. ' when this call renders ' . $scenario->projectRelative('shown.latte') . '.';
	}

	private static function show(bool $generic, string $extends = ''): string
	{
		$doc = $generic ? '/** @orisai-nette-latte-generic-render $t */' : '';

		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchShow {$extends}
{

	{$doc}
	public function show(Nette\\Application\\UI\\Template \$t): void
	{
		\$t->setFile(__DIR__ . '/shown.latte');
		\$t->render();
	}

}

PHP;
	}

	private static function base(bool $generic): string
	{
		$doc = $generic ? '/** @orisai-nette-latte-generic-render $t */' : '';

		return <<<PHP
<?php declare(strict_types = 1);

abstract class ScratchBase
{

	{$doc}
	abstract public function show(Nette\\Application\\UI\\Template \$t): void;

}

PHP;
	}

	private static function caller(bool $assigns): string
	{
		$assignment = $assigns ? '$this->template->a = 1;' : '';

		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchCaller extends Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		{$assignment}
		(new ScratchShow())->show(\$this->getTemplate());
	}

}

PHP;
	}

}
