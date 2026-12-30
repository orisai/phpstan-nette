<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Latte\Engine;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A write on a control's template outside its render paths added, renamed and removed, the template and the control
 * untouched, settles a warm run on a cold one's findings; so does what a render of an unknown file passes.
 */
final class OutsideTemplateWritesInvalidationTest extends LatteInvalidationMatrixCase
{

	private const CHILD = 'ScratchChildControl';

	private const OPEN = 'ScratchOpenRenderer';

	private const HOST = 'ScratchHostPresenter';

	public function testAWriteAddedRenamedAndRemoved(): void
	{
		$undefined = 'child.latte:1 :: variable.undefined :: Undefined variable: $fromFactory';
		$possibly = static fn (InvalidationScenario $scenario): array => [
			'child.latte:1 :: variable.undefined :: Variable $fromFactory might not be defined.'
				. ' | It is assigned on a template of ' . self::CHILD . ' in '
				. $scenario->projectRelative(
					self::HOST . '.php',
				) . ', outside the render paths the analysis follows.',
		];
		$this->assertScenario(
			'outside-template-writes',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromFactory = 1;'),
					),
					'expect' => $possibly,
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromElsewhere = 1;'),
					),
					'expect' => [$undefined],
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromFactory = 1;'),
					),
					'expect' => $possibly,
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource(''),
					),
					'expect' => [$undefined],
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write(self::CHILD . '.php', self::childSource());
				$scenario->write(self::HOST . '.php', self::hostSource(''));
				$scenario->write('child.latte', "{\$fromFactory + 1}\n");
			},
			[$undefined],
		);
	}

	/**
	 * Only the template reading a variable a render of an unknown file passes is re-analysed beside the renderer.
	 */
	public function testARenderOfAnUnknownFilePassingAnotherVariable(): void
	{
		$undefined = 'child.latte:1 :: variable.undefined :: Undefined variable: $fromFactory';
		$possibly = 'child.latte:1 :: variable.undefined :: Variable $fromFactory might not be defined.'
			. ' | It is assigned when ' . self::OPEN . '::show() renders a template whose path is not known.';
		$opaque = self::OPEN . '.php:11 :: orisai.nette.latte.fileDiscoveryOpaque :: Template file discovery is opaque.'
			. ' | render argument of a Latte engine is not statically resolvable.';
		$this->assertScenario(
			'open-render',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::OPEN . '.php',
						self::openSource("['fromFactory' => 1]"),
					),
					'expect' => [$opaque, $possibly],
					'reanalysed' => [self::OPEN . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::OPEN . '.php',
						self::openSource("['fromFactory' => 1, 'unread' => 1]"),
					),
					'expect' => [$opaque, $possibly],
					'reanalysed' => [self::OPEN . '.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::OPEN . '.php',
						self::openSource("['unread' => 1]"),
					),
					'expect' => [$opaque, $undefined],
					'reanalysed' => [self::OPEN . '.php', 'child.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write(self::CHILD . '.php', self::childSource());
				$scenario->write(self::OPEN . '.php', self::openSource('[]'));
				$scenario->write('child.latte', "{\$fromFactory + 1}\n");
			},
			[$opaque, $undefined],
		);
	}

	public function testARenderOfAnUnknownFileRegisteringAFilter(): void
	{
		$unknown = "child.latte:1 :: orisai.nette.latte.unknownFilter :: Unknown Latte filter 'shout'.";
		$possibly = "child.latte:1 :: orisai.nette.latte.possiblyUnknownFilter :: Latte filter 'shout' might not exist."
			. ' | It is registered when ' . self::OPEN . '::show() renders a template whose path is not known.';
		$opaque = self::OPEN . '.php:11 :: orisai.nette.latte.fileDiscoveryOpaque :: Template file discovery is opaque.'
			. ' | render argument of a Latte engine is not statically resolvable.';
		$this->assertScenario(
			'open-render-filter',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::OPEN . '.php',
						self::openSource('[]', " \$latte->addFilter('shout', 'strtoupper');"),
					),
					'expect' => [$opaque, $possibly],
					'reanalysed' => [self::OPEN . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::OPEN . '.php',
						self::openSource('[]'),
					),
					'expect' => [$opaque, $unknown],
					'reanalysed' => [self::OPEN . '.php', 'child.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write(self::CHILD . '.php', self::childSource());
				$scenario->write(self::OPEN . '.php', self::openSource('[]'));
				$scenario->write('child.latte', "{='a'|shout}\n");
			},
			[$opaque, $unknown],
		);
	}

	private static function openSource(string $parameters, string $setup = ''): string
	{
		$open = self::OPEN;
		$engine = '\\' . Engine::class;

		return <<<PHP
<?php declare(strict_types = 1);

/** @api */
final class $open
{

	public function show(string \$file): string
	{
		\$latte = new $engine();$setup

		return \$latte->renderToString(\$file, $parameters);
	}

}

PHP;
	}

	private static function childSource(): string
	{
		$child = self::CHILD;

		return <<<PHP
<?php declare(strict_types = 1);

final class $child extends \\Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/child.latte');
		\$template->render();
	}

}

PHP;
	}

	private static function hostSource(string $write): string
	{
		$host = self::HOST;
		$child = self::CHILD;

		return <<<PHP
<?php declare(strict_types = 1);

final class $host extends \\Nette\\Application\\UI\\Presenter
{

	protected function createComponentChild(): $child
	{
		\$child = new $child();
		\$this->addComponent(\$child, 'child');
		$write

		return \$child;
	}

}

PHP;
	}

}
