<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Component\Access\FileBindings;
use OriPhpstan\Nette\Component\Access\WrittenNames;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\WrittenName;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

final class WrittenNamesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @param list<string>|null $expected
	 *
	 * @dataProvider provideNames
	 */
	public function testTheNamesWritten(string $body, ?array $expected): void
	{
		$parser = self::getContainer()->getService('currentPhpVersionSimpleDirectParser');
		assert($parser instanceof Parser);
		$nodes = $parser->parseString('<?php class A { function a($name, $all) { ' . $body . ' } }');
		$read = (new NodeFinder())->findFirst(
			$nodes,
			static fn ($node): bool => $node instanceof ArrayDimFetch
				&& $node->var instanceof Variable
				&& $node->var->name === 'this',
		);
		assert($read instanceof ArrayDimFetch);

		self::assertSame($expected, WrittenNames::of($read->dim, new FileBindings($nodes)));
	}

	/**
	 * @return iterable<string, array{string, list<string>|null}>
	 */
	public static function provideNames(): iterable
	{
		yield 'no name' => ['$this[] = 1;', null];
		yield 'a literal' => ['$this["a"];', ['a']];
		yield 'an integer' => ['$this[1];', ['1']];
		yield 'a parameter' => ['$this[$name];', null];
		yield 'a parameter written' => ['$name = "a"; $this[$name];', null];
		yield 'a local' => ['$one = "a"; $this[$one];', ['a']];
		yield 'a local of several writes' => ['$one = "a"; if ($name) { $one = "b"; } $this[$one];', ['a', 'b']];
		yield 'a local with an unknown write' => ['$one = "a"; $one = $name; $this[$one];', null];
		yield 'a local appended to' => ['$one = "a"; $one .= $name; $this[$one];', null];
		yield 'a ternary' => ['$this[$name ? "a" : "b"];', ['a', 'b']];
		yield 'a short ternary' => ['$this[$name ?: "b"];', null];
		yield 'a match' => ['$this[match ($name) { 1 => "a", 2 => "b", default => throw new \Exception() }];', ['a', 'b']];
		yield 'a concatenation' => ['$this[($name ? "a" : "b") . "-c"];', ['a-c', 'b-c']];
		yield 'a concatenation of a parameter' => ['$this["a" . $name];', null];
		yield 'a concatenation of a constant' => ['$this["a" . self::B];', null];
		yield 'a loop' => ['foreach (["a", "b"] as $one) { $this[$one]; }', ['a', 'b']];
		yield 'a loop over keys' => ['foreach (["a" => 1, "b" => 2] as $one => $_) { $this[$one]; }', ['a', 'b']];
		yield 'a loop over a list by its keys' => ['foreach (["a"] as $one => $_) { $this[$one]; }', null];
		yield 'a loop over a local' => ['$list = ["a"]; foreach ($list as $one) { $this[$one]; }', ['a']];
		yield 'a loop over a parameter' => ['foreach ($all as $one) { $this[$one]; }', null];
		yield 'a key written elsewhere' => ['$one = "a"; foreach ($all as $one => $_) { $this[$one]; }', null];
		yield 'an array added to' => ['$list = ["a"]; $list[] = $name; foreach ($list as $one) { $this[$one]; }', null];
		yield 'an array handed over' => ['$list = ["a"]; sort($list); foreach ($list as $one) { $this[$one]; }', null];
		yield 'an array written through a loop' => [
			'$list = ["a"]; foreach ($list as &$one) { $one = $name; } foreach ($list as $two) { $this[$two]; }',
			null,
		];

		yield 'an unpacked array' => ['foreach (["a", ...$all] as $one) { $this[$one]; }', null];
		yield 'an empty array' => ['foreach ([] as $one) { $this[$one]; }', null];
		yield 'eight names' => [
			'foreach (["a", "b", "c", "d", "e", "f", "g", "h"] as $one) { $this[$one]; }',
			['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'],
		];

		yield 'nine names' => [
			'foreach (["a", "b", "c", "d", "e", "f", "g", "h", "i"] as $one) { $this[$one]; }',
			null,
		];

		yield 'a constant' => ['$this[self::B];', ['&self::B']];
		yield 'the class name' => ['$this[self::class];', null];
		yield 'a constant of a variable' => ['$this[$name::B];', null];
		yield 'a constant a subclass may change' => ['$this[static::B];', null];
		yield 'a loop over a constant' => ['foreach (\B::C as $one) { $this[$one]; }', ['&B::C[]']];
		yield 'a loop over the keys of a constant' => [
			'foreach (\B::C as $one => $_) { $this[$one]; }',
			['&B::C{}'],
		];

		yield 'a variable of a closure' => [
			'$one = "a"; $f = function () use ($one) { $this[$one]; };',
			['a'],
		];

		yield 'itself' => ['$one = $one; $this[$one];', null];
		yield 'an array of itself' => ['$list = $list; foreach ($list as $one) { $this[$one]; }', null];
	}

	/**
	 * @param list<string>|null $expected
	 *
	 * @dataProvider provideConstants
	 */
	public function testTheNamesOfAConstant(string $constant, ?array $expected): void
	{
		$names = WrittenNames::resolve($constant, WrittenName::class, self::createReflectionProvider());

		self::assertSame($expected, $names === null ? null : $names[0]);
	}

	/**
	 * @return iterable<string, array{string, list<string>|null}>
	 */
	public static function provideConstants(): iterable
	{
		yield 'a string' => ['&self::ONE', ['one']];
		yield 'of another class' => ['&' . WrittenName::class . '::ONE', ['one']];
		yield 'the items' => ['&self::LIST[]', ['one', 'two']];
		yield 'the keys' => ['&self::MAP{}', ['one', 'two']];
		yield 'an array as a name' => ['&self::LIST', null];
		yield 'items of a string' => ['&self::ONE[]', null];
		yield 'items that are no names' => ['&self::NESTED[]', null];
		yield 'too many items' => ['&self::MANY[]', null];
		yield 'an empty array' => ['&self::NONE[]', null];
		yield 'no such constant' => ['&self::MISSING', null];
		yield 'no such class' => ['&Missing::ONE', null];
	}

}
