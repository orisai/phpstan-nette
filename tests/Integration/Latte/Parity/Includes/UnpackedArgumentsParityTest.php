<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes;

use Error;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use const PHP_VERSION_ID;

// Runtime pins of what ArgTyper reads off an include's arguments, on every Latte line: the arguments compile to one PHP
// array, so an unpacked array provides its string keys, a later item overrides an earlier one in both directions, a
// key expression names the variable by its value (a literal array, an assignment and a ternary of them evaluated as
// written), and a block parameter takes an unpacked key by name, a position
// winning over the name.
final class UnpackedArgumentsParityTest extends BaseTestCase
{

	private const PART = '{$a}';

	public function testLaterItemOverridesEarlierOneInBothDirections(): void
	{
		$this->requireStringKeyUnpacking();

		self::assertSame(
			'SPREAD',
			$this->render("{include 'part.latte', a: 'WRITTEN', ...\$args}", ['args' => ['a' => 'SPREAD']]),
		);
		self::assertSame(
			'WRITTEN',
			$this->render("{include 'part.latte', ...\$args, a: 'WRITTEN'}", ['args' => ['a' => 'SPREAD']]),
		);
	}

	public function testKeyExpressionAndStringKeyNameTheVariable(): void
	{
		self::assertSame('KEY', $this->render("{include 'part.latte', \$k => 'KEY'}", ['k' => 'a']));
		self::assertSame('LITERAL', $this->render("{include 'part.latte', 'a' => 'LITERAL'}", []));
	}

	public function testLiteralArrayAndComputedKeyProvideWhatTheyEvaluateTo(): void
	{
		$this->requireStringKeyUnpacking();

		self::assertSame('LITERAL', $this->render("{include 'part.latte', ...['a' => 'LITERAL']}", []));
		self::assertSame('LAST', $this->render("{include 'part.latte', ...['a' => 'FIRST', 'a' => 'LAST']}", []));
		self::assertSame('ASSIGNED', $this->render("{include 'part.latte', ...(\$x = ['a' => 'ASSIGNED'])}", []));
		self::assertSame(
			'ELSE',
			$this->render("{include 'part.latte', ...(\$n ? ['b' => 'IF'] : ['a' => 'ELSE'])}", ['n' => 0]),
		);
		self::assertSame(
			'UNPARENTHESISED',
			$this->render("{include 'part.latte', ...\$n ? ['a' => 'UNPARENTHESISED'] : []}", ['n' => 1]),
		);
		self::assertSame('COMPUTED', $this->render("{include 'part.latte', (\$k = 'a') => 'COMPUTED'}", []));
		self::assertSame(
			'BRANCH',
			$this->render("{include 'part.latte', (\$n ? 'b' : 'a') => 'BRANCH'}", ['n' => 0]),
		);
	}

	public function testBlockParameterTakesUnpackedKeyByNameAndPositionFirst(): void
	{
		$this->requireStringKeyUnpacking();

		$template = '{define blk, $a}{$a}{/define}{include blk, ...$args}';
		self::assertSame('NAMED', $this->render($template, ['args' => ['a' => 'NAMED']]));
		self::assertSame('POSITIONAL', $this->render($template, ['args' => ['a' => 'NAMED', 0 => 'POSITIONAL']]));
	}

	public function testStringKeysCannotBeUnpackedBeforePhp81(): void
	{
		if (PHP_VERSION_ID >= 80_100) {
			self::markTestSkipped('PHP 8.1 unpacks string keys.');
		}

		$this->expectException(Error::class);
		$this->expectExceptionMessage('Cannot unpack array with string keys');
		$this->render("{include 'part.latte', ...\$args}", ['args' => ['a' => 'SPREAD']]);
	}

	private function requireStringKeyUnpacking(): void
	{
		if (PHP_VERSION_ID < 80_100) {
			self::markTestSkipped('PHP 8.1 unpacks string keys.');
		}
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function render(string $main, array $params): string
	{
		$engine = new Engine();
		$engine->setLoader(new StringLoader(['main' => $main, 'part.latte' => self::PART]));

		return $engine->renderToString('main', $params);
	}

}
