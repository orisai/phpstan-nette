<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use OriPhpstan\Nette\Component\Adds\ComponentAdd;
use OriPhpstan\Nette\Component\Adds\ComponentAddExtractor;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_filter;
use function array_values;

final class ComponentAddExtractorTest extends TestCase
{

	use VersionGroupGate;

	public function testTheReceiversOfElementWritesComeFromWhatTheVariableMayHold(): void
	{
		self::assertSame(
			[
				['A', '__construct', [['property', 'onAnything']], []],
				['A', '__construct{closure}', [['this']], ['lit', 'later']],
				['A', 'm', [['unknown']], ['lit', 'destructured']],
				['A', 'm', [['unknown']], []],
				['A', 'm', [['unknown']], ['lit', 'matched']],
				['A', 'm', [['this']], ['lit', 'own']],
				['T', 'm', [['trait', 'T']], []],
			],
			self::adds(<<<'PHP'
<?php

class A
{

	public function __construct()
	{
		$this['built'] = 1;
		$this->onAnything[] = function (): void {
			$this['later'] = 1;
		};
	}

	public function m(): void
	{
		$undefined['never'] = 1;
		$list = [];
		$list[] = 1;
		$args = ['name' => $list];
		[$destructured] = $args;
		$destructured['destructured'] = 1;
		foreach ($args as [$inner]) {
			$inner[] = 1;
		}

		implode(',', $read);
		$read['read'] = 1;
		preg_match('~x~', 'x', $matches);
		$matches['matched'] = 1;
		$this['own'] = 1;
	}

}

trait T
{

	public function m(string $name): void
	{
		$this[$name] = 1;
	}

}
PHP),
		);
	}

	// The hops of one expression are not counted against the assignments followed back, a constructor's parameter is
	// marked with its position for the calls that pass it, a static property is one, and a list of two values the
	// second of which is a number is no callable.
	public function testAValueIsFollowedToTheEndOfItsChainAndAConstructorParameterToItsCalls(): void
	{
		$code = <<<'PHP'
<?php

class A
{

	public function __construct(?Nette\ComponentModel\IContainer $parent, int $count, ...$rest)
	{
		parent::__construct($parent, $count, $rest);
	}

	public function m(Nette\ComponentModel\IContainer $parent): void
	{
		$grid = new G();
		$grid->a()->b()->c()->d()->e()->onClick[] = 1;
		$one = new E();
		$two = $one->rows();
		$three = $two[0];
		$four = $three;
		foreach ($four as $value) {
			v($value, $parent);
		}

		self::$cache[$value] = 1;
		$column = 1;
		$grid->set([$column++, 1], [$column, 2]);
	}

}
PHP;
		self::assertSame(
			[
				['A', 'm', [['prop', 'onClick', 'call', 'e', 'call', 'd', 'call', 'c', 'call', 'b', 'call', 'a', 'new', 'G']], []],
				['A', 'm', [['sprop', 'self', 'cache']], []],
			],
			self::adds($code),
		);
		self::assertSame(
			[
				['A', '__construct', [['param', '0', 'type', 'Nette\\ComponentModel\\IContainer']], 0],
				['A', '__construct', [['unknown']], 2],
				['A', 'm', [['iter', 'dim', 'call', 'rows', 'new', 'E']], 0],
				['A', 'm', [['type', 'Nette\\ComponentModel\\IContainer']], 1],
			],
			self::hands($code),
		);
	}

	/**
	 * @return list<array{string|null, string, list<list<string>>, int}>
	 */
	private static function hands(string $code): array
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$ast = (new NodeTraverser(new NameResolver()))->traverse($parser->parse($code) ?? []);
		$hands = [];
		foreach ((new ComponentAddExtractor())->extract($ast)[0] as $add) {
			if ($add[0] === ComponentAdd::HAND && $add[3] !== [['none']]) {
				$hands[] = [$add[1], $add[2], $add[3], $add[6]];
			}
		}

		return $hands;
	}

	/**
	 * @return list<array{string|null, string, list<list<string>>, list<string>}>
	 */
	private static function adds(string $code): array
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$ast = (new NodeTraverser(new NameResolver()))->traverse($parser->parse($code) ?? []);
		$adds = [];
		foreach ((new ComponentAddExtractor())->extract($ast)[0] as $add) {
			if ($add[0] === ComponentAdd::ADD) {
				$adds[] = [$add[1], $add[2], $add[3], $add[4]];
			}
		}

		return array_values(array_filter($adds, static fn (array $add): bool => $add[3] !== ['lit', 'built']));
	}

}
