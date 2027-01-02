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
use function array_map;
use function array_values;

final class ComponentAddExtractorTest extends TestCase
{

	use VersionGroupGate;

	public function testTheReceiversOfElementWritesComeFromWhatTheVariableMayHold(): void
	{
		self::assertSame(
			[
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
		$this['built'] = v();
		$this->onAnything[] = function (): void {
			$this['later'] = v();
		};
	}

	public function m(): void
	{
		$undefined['never'] = v();
		$list = [];
		$list[] = v();
		$args = ['name' => $list];
		[$destructured] = $args;
		$destructured['destructured'] = v();
		foreach ($args as [$inner]) {
			$inner[] = v();
		}

		implode(',', $read);
		$read['read'] = v();
		preg_match('~x~', 'x', $matches);
		$matches['matched'] = v();
		$this['own'] = v();
	}

}

trait T
{

	public function m(string $name): void
	{
		$this[$name] = v();
	}

}
PHP),
		);
	}

	/**
	 * The hops of one expression do not count against the assignments followed back, a static property is one value,
	 * and a list whose second value is a number is no callable.
	 */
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
		$grid->a()->b()->c()->d()->e()->onClick[] = v();
		$one = new E();
		$two = $one->rows();
		$three = $two[0];
		$four = $three;
		foreach ($four as $value) {
			v($value, $parent);
		}

		self::$cache[$value] = v();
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
				['A', 'm', [['type', 'Nette\\ComponentModel\\IContainer', '#0']], 1],
			],
			self::hands($code),
		);
	}

	/** `lookup(X::class)` keeps the class in the call's name, a lookup of anything else does not. */
	public function testALookupOfALiteralClassKeepsTheClass(): void
	{
		$code = <<<'PHP'
<?php

class A
{

	public function m(Nette\Forms\Controls\SubmitButton $button, string $type): void
	{
		v($button->lookup(Nette\Forms\Container::class));
		v($button->lookup(type: Nette\Forms\Container::class, throw: false));
		v($button->lookup($type));
		v($button->lookup(static::class));
		v($button?->lookup(Nette\Forms\Form::class));
	}

}
PHP;
		$button = ['type', 'Nette\\Forms\\Controls\\SubmitButton', '#0'];
		self::assertSame(
			[
				['A', 'm', [['call', 'lookup:Nette\\Forms\\Container', ...$button]], 0],
				['A', 'm', [['call', 'lookup', ...$button]], 0],
				['A', 'm', [['call', 'lookup:Nette\\Forms\\Form', ...$button]], 0],
			],
			self::hands($code),
		);
	}

	/**
	 * A closure, an array, a literal, an operator's result, a variable only assigned one and a scalar parameter add
	 * nothing; a destructuring target and a list whose second value is no string are no callables.
	 */
	public function testAValueThatCannotBeAComponentAddsNothing(): void
	{
		// The body's evidence for its untyped parameter: the classes it creates and the calls it makes; the method and the
		// position of the parameter, for the calls giving it a component.
		$untyped = ['untyped', "nGrid\x1enOther\x1ecfunc\x1fv\x1ecstatic\x1fparent\x1faddComponent", 'm', '0'];
		self::assertSame(
			[
				['A', 'm', [$untyped], ['lit', 'new'], ['Grid']],
				['A', 'm', [$untyped], ['lit', 'either'], ['Grid', 'Other']],
				['A', 'm', [$untyped], ['lit', 'call'], []],
				['A', 'm', [$untyped], ['lit', 'untyped'], []],
				['A', 'm', [$untyped], ['lit', 'object'], []],
				['A', 'm', [$untyped], ['lit', 'referenced'], []],
				['A', 'm', [$untyped], ['lit', 'coalesced'], []],
				['A', 'm', [$untyped], ['lit', 'piped'], []],
				['A', 'm', [$untyped], ['lit', 'enum'], []],
				['A', 'm', [$untyped], ['lit', 'byAddComponent'], []],
				['A', 'm', [$untyped], [], []],
				['A', 'm', [['this']], ['lit', 'parent'], []],
				['A', 'm', [$untyped], ['lit', 'destructured'], []],
				['A', 'm', [['this']], [], []],
			],
			self::valuedAdds(<<<'PHP'
<?php

class A
{

	public function m($c, string $text, $untyped, int ...$numbers): void
	{
		$c->onClick[] = function (): void {
		};
		$c->onRender[] = fn () => 1;
		$c['array'] = [1, 2];
		$c['string'] = 'x';
		$c['interpolated'] = "x{$text}";
		$c['number'] = 1.5;
		$c['null'] = null;
		$c['bool'] = !$text;
		$c['sum'] = $text . 'x' . 1 + 2;
		$c['compared'] = $text === 'x';
		$c['cast'] = (int) $text;
		$c['class'] = A::class;
		$c['text'] = $text;
		$c['numbers'] = $numbers;
		$c['concat'] .= 'x';
		$c['increment']++;
		$row = [];
		$row['x'] = 1;
		$c['row'] = $row;
		$count = 1;
		$count = $count + 1;
		$c['count'] = $count;
		$c['ternary'] = $text ? 'a' : null;
		$c['new'] = new Grid();
		$c['either'] = $text ? new Grid() : new Other();
		$c['call'] = v();
		$c['untyped'] = $untyped;
		$c['object'] = (object) $text;
		$referenced = 1;
		$alias = &$referenced;
		$c['referenced'] = $referenced;
		$coalesced = null;
		$coalesced ??= v();
		$c['coalesced'] = $coalesced;
		$c['piped'] = $text |> v(...);
		$c['enum'] = E::Case;
		$c->addComponent(fn () => 1, 'byClosure');
		$c->addComponent(v(), 'byAddComponent');
		$c->offsetSet('byOffsetSet', [1]);
		$c[] = v();
		parent::addComponent(v(), 'parent');
		[$c['destructured'], $method] = v();
		$c->set([$text, ['a' => 1]], [$text, null], [$text, $text + 1]);
		[$this, $method];
	}

}
PHP),
		);
	}

	public function testTheTypeOfAParameterIsThatOfTheTagPhpstanTakes(): void
	{
		$receivers = [];
		foreach ([
			'mixed data' => "@param object \$c\n * @phpstan-param mixed \$c",
			'not mixed' => "@phpstan-param object \$c\n * @param mixed \$c",
			'phan' => '@phan-param mixed $c',
		] as $case => $tags) {
			$adds = self::adds("<?php\n/**\n * {$tags}\n */\nfunction m(\$c) {\n\t\$c['x'] = v();\n}\n");
			$receivers[$case] = array_map(static fn (array $add): string => $add[2][0][0], $adds);
		}

		self::assertSame(['mixed data' => [], 'not mixed' => ['untyped'], 'phan' => []], $receivers);
	}

	public function testTheItemsOfAParameterAreThoseOfTheTagPhpstanTakes(): void
	{
		$receivers = [];
		foreach ([
			'items' => "@param array \$c\n * @phpstan-param list<Grid> \$c",
			'no items' => "@phpstan-param array \$c\n * @param list<Grid> \$c",
			'none' => '@return void',
		] as $case => $tags) {
			$adds = self::adds("<?php\n/**\n * {$tags}\n */\nfunction m(array \$c) {\n\t\$c[0]['x'] = v();\n}\n");
			$receivers[$case] = array_map(static fn (array $add): string => $add[2][0][1], $adds);
		}

		self::assertSame(['items' => ['declared'], 'no items' => ['untyped'], 'none' => ['untyped']], $receivers);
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

	/**
	 * @return list<array{string|null, string, list<list<string>>, list<string>, list<string>}>
	 */
	private static function valuedAdds(string $code): array
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$ast = (new NodeTraverser(new NameResolver()))->traverse($parser->parse($code) ?? []);
		$adds = [];
		foreach ((new ComponentAddExtractor())->extract($ast)[0] as $add) {
			if ($add[0] === ComponentAdd::ADD) {
				$adds[] = [$add[1], $add[2], $add[3], $add[4], $add[9]];
			}
		}

		return $adds;
	}

}
