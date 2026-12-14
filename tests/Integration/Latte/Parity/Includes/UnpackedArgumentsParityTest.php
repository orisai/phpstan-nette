<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Includes;

use Error;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use const PHP_VERSION_ID;

/**
 * What ArgTyper reads off an include's arguments, at runtime on every Latte line: unpacked keys, overrides, key
 * expressions and block parameters.
 */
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
