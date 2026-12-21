<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use OriPhpstan\Nette\Latte\Includes\ArgTyper;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_map;
use function str_replace;

/** Pins the argument grammar through the installed adapter, on every Latte line. */
final class ArgTyperTest extends BaseTestCase
{

	public function testAllNamedArgsHaveNoPositionalArgs(): void
	{
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('x: 1, y: 2')));
	}

	public function testAllArrowNamedArgsHaveNoPositionalArgs(): void
	{
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('x => 1, y => 2')));
	}

	public function testEmptyArgsHaveNoPositionalArgs(): void
	{
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('')));
	}

	public function testExpandOnlyHasNoPositionalArgs(): void
	{
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('(expand) $args')));
	}

	public function testBareVariableIsPositional(): void
	{
		self::assertTrue(self::typer()->hasPositionalArgs($this->siteWithArgs('$x')));
	}

	public function testBareLiteralAfterNamedArgIsStillPositional(): void
	{
		self::assertTrue(self::typer()->hasPositionalArgs($this->siteWithArgs("x: 1, 'literal'")));
	}

	public function testBareFunctionCallLikeExpressionIsPositional(): void
	{
		self::assertTrue(self::typer()->hasPositionalArgs($this->siteWithArgs('someFunc($x)')));
	}

	public function testWhatAModelTypedIsProvidedWhateverTheArguments(): void
	{
		$provided = [
			'vars' => ['row' => '\\App\\Row', 'item' => 'mixed'],
			'maybe' => ['extra' => ['int', 'is passed on some renders only']],
			'open' => false,
			'opener' => 'passes the variables of the grid',
		];
		$site = new IncludeTarget(
			'include',
			IncludeTarget::KIND_STATIC_FILE,
			'a.latte',
			'a.latte',
			'...$x',
			3,
			null,
			$provided,
		);

		self::assertSame($provided, self::typer()->typeArgs($site, TemplateContext::root(['x' => 'array'])));
		self::assertSame([], self::typer()->callClasses($site, TemplateContext::root([])));
	}

	public function testNamedArgsAreTypedFromLiteralsAndContextVariables(): void
	{
		$context = TemplateContext::root(['user' => 'App\User', 'count' => 'int']);
		$site = $this->siteWithArgs(
			"a: \$user, b => 1, c: 1.5, d: 'str', e: true, f: FALSE, g: null, h: \$count + 1, i: \$missing, j: [1, 2]",
		);

		self::assertSame(
			[
				'vars' => [
					'a' => 'App\User',
					'b' => 'int',
					'c' => 'float',
					'd' => 'string',
					'e' => 'bool',
					'f' => 'bool',
					'g' => 'null',
					'h' => 'mixed',
					'i' => 'mixed',
					'j' => 'mixed',
				],
				'maybe' => [],
				'open' => false,
				'opener' => null,
			],
			self::typer()->typeArgs($site, $context),
		);
	}

	public function testSpreadOpensTheArgListAndIsNeverASource(): void
	{
		$site = $this->siteWithArgs('x: 1, (expand) $args, $y');

		self::assertSame(
			['vars' => ['x' => 'mixed'], 'maybe' => [], 'open' => true, 'opener' => 'unpacks $args (mixed), whose keys are not known'],
			self::typer()->typeArgs($site, TemplateContext::root([])),
		);
		self::assertSame(['1', '$y'], self::typer()->argSources($site));
		self::assertSame([['x', '1']], self::typer()->namedArgSources($site));
	}

	public function testSpreadOfShapesProvidesItsKeysInOrder(): void
	{
		$context = TemplateContext::root([
			'args' => 'array{a: int, b?: string}|array{a: float, c: bool}',
			'list' => 'list{int}',
			'open' => 'array{a: int, ...}',
		]);

		self::assertSame(
			[
				'vars' => ['x' => 'int', 'a' => 'float|int'],
				'maybe' => [
					'b' => ['string', "unpacks \$args (array{a: int, b?: string}|array{a: float, c: bool}), which might not have the key 'b'"],
					'c' => ['bool', "unpacks \$args (array{a: int, b?: string}|array{a: float, c: bool}), which might not have the key 'c'"],
				],
				'open' => false,
				'opener' => null,
			],
			self::typer()->typeArgs($this->siteWithArgs('x: 1, ...$args'), $context),
		);
		self::assertSame(
			[
				'vars' => ['a' => 'mixed', 'b' => 'int'],
				'maybe' => [],
				'open' => true,
				'opener' => 'unpacks $list (list{int}), whose keys are not known',
			],
			self::typer()->typeArgs($this->siteWithArgs('a: 1, ...$list, ...$open, b: 2'), $context),
		);
	}

	public function testKeysOfConstantStringTypeAreNames(): void
	{
		$context = TemplateContext::root(['k' => "'a'", 'ks' => "'a'|'b'", 'n' => 'string']);

		self::assertSame(
			['vars' => ['a' => 'int', 'c' => 'int'], 'maybe' => [], 'open' => false, 'opener' => null],
			self::typer()->typeArgs($this->siteWithArgs("\$k => 1, 'c' => 2, 0 => 3"), $context),
		);
		self::assertSame(
			[
				'vars' => ['a' => 'int|string'],
				'maybe' => ['b' => ['int', "names a key by \$ks ('a'|'b'), which might be another one"]],
				'open' => false,
				'opener' => null,
			],
			self::typer()->typeArgs($this->siteWithArgs("a: 'x', \$ks => 1"), $context),
		);
		self::assertSame(
			['vars' => ['a' => 'mixed'], 'maybe' => [], 'open' => true, 'opener' => 'names a key by $n (string), whose value is not known'],
			self::typer()->typeArgs($this->siteWithArgs('a: 1, $n => 2'), $context),
		);
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('$n => 2, ...$x')));
		self::assertSame([], self::typer()->argSources($this->siteWithArgs('$n => 2, ...$x')));
	}

	public function testLiteralsAndTheirAssignmentsAreProvenByTheirType(): void
	{
		$context = TemplateContext::root(['k' => "'a'", 'args' => 'array{b: string}', 'n' => 'int']);

		self::assertSame(
			['vars' => ['a' => 'int', 'b' => 'string', 'c' => 'int', 'd' => 'mixed', 'e' => 'bool'], 'maybe' => [], 'open' => false, 'opener' => null],
			self::typer()->typeArgs(
				$this->siteWithArgs(
					"...['a' => 1, 'b' => 'x', 'a' => \$n], ...(\$x = ['c' => 2]), ('d') => f(), (\$y = \$k) => 2, ...['e' => true]",
				),
				$context,
			),
		);
		self::assertSame(
			['vars' => ['a' => 'mixed'], 'maybe' => [], 'open' => false, 'opener' => null],
			self::typer()->typeArgs($this->siteWithArgs("(\$z = 'a') => \$undefined"), $context),
		);
		self::assertSame(
			[
				'vars' => ['b' => 'int|string'],
				'maybe' => [
					'a' => ['int', "unpacks \$n ? ['a' => 1, 'b' => 2] : \$args (array{'a': int, 'b': int}|array{b: string}), which might not have the key 'a'"],
					'c' => ['int', "names a key by \$n ? 'c' : 'd' ('c'|'d'), which might be another one"],
					'd' => ['int', "names a key by \$n ? 'c' : 'd' ('c'|'d'), which might be another one"],
				],
				'open' => false,
				'opener' => null,
			],
			self::typer()->typeArgs(
				$this->siteWithArgs("...\$n ? ['a' => 1, 'b' => 2] : \$args, \$n ? 'c' : 'd' => 3"),
				$context,
			),
		);

		self::assertSame(
			['vars' => ['a' => 'int'], 'maybe' => [], 'open' => false, 'opener' => null],
			self::typer()->typeArgs($this->siteWithArgs("...['a' => 1, 2, 3 => 4]"), $context),
		);
		self::assertTrue(self::typer()->hasPositionalArgs($this->siteWithArgs("...['a' => 1, 2]")));
		self::assertTrue(self::typer()->hasPositionalArgs($this->siteWithArgs('...[3 => 4]')));
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs("...['a' => 1, ...\$args]")));
		self::assertFalse(self::typer()->hasPositionalArgs($this->siteWithArgs('...f()')));

		foreach (['...[A => 1]', '...[a: 1]', "...['a' => 1, ...\$args]", "...['1' => 1]", '...f()', 'C::K => 1', '($i = 1) => 1', "...[\"a'\" => 1]"] as $args) {
			self::assertTrue(self::typer()->typeArgs($this->siteWithArgs($args), $context)['open'], $args);
		}
	}

	public function testArgSourcesKeepCallOrderAndStripNamePrefixes(): void
	{
		$site = $this->siteWithArgs("strtoupper('hi'), name: \$order->getItem(), 'A' . 'B', key => [1, 2]");

		self::assertSame(
			['strtoupper (\'hi\')', '$order->getItem()', '\'A\' . \'B\'', '[1, 2]'],
			array_map(
				static fn (string $source): string => str_replace('strtoupper(', 'strtoupper (', $source),
				self::typer()->argSources($site),
			),
		);
		self::assertSame(
			[['name', '$order->getItem()'], ['key', '[1, 2]']],
			self::typer()->namedArgSources($site),
		);
	}

	public function testCommaInsideBracketsDoesNotSplitAnArgument(): void
	{
		$site = $this->siteWithArgs('a: f($x, $y), b: [1, 2], c: "s, t"');

		self::assertSame(
			[['a', 'f($x, $y)'], ['b', '[1, 2]'], ['c', '"s, t"']],
			self::typer()->namedArgSources($site),
		);
	}

	private static function typer(): ArgTyper
	{
		return new ArgTyper(TestAdapter::accessor());
	}

	private function siteWithArgs(string $argsSource): IncludeTarget
	{
		return new IncludeTarget('include', IncludeTarget::KIND_STATIC_BLOCK, 'b', null, $argsSource, 1);
	}

}
