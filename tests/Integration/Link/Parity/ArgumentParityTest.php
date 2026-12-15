<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use DateTimeImmutable;
use Nette\Application\UI\InvalidLinkException;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function sprintf;
use function str_contains;
use function str_replace;

/**
 * Arguments of a link to an action or a signal: how positional and named ones map to the method's parameters, which
 * method is read, what is missing, what is too many and how values convert to the declared types.
 */
final class ArgumentParityTest extends LinkParityTestCase
{

	public function testPositionalAndNamedArguments(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: /?id=3&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', [3])),
		);
		self::assertSame(
			'ok: /?id=4&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', ['id' => 4])),
		);
		self::assertSame(
			'ok: /?id=3&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', 3)),
		);
		// The positional argument silently wins over the named one of the same parameter.
		self::assertSame(
			'ok: /?id=5&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', [5, 'id' => 6])),
		);
	}

	public function testVariadicCallOfLink(): void
	{
		$source = $this->source();
		// Two arguments beside the destination are positional arguments, an array among them one argument.
		self::assertSame(
			InvalidLinkException::class . ': Passed more parameters than method SourcePresenter::actionEdit() expects.',
			self::outcome(static fn () => $source->link('edit', 1, 2)),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $id passed to SourcePresenter::actionEdit() must be int, array given.',
			self::outcome(static fn () => $source->link('edit', [1], 2)),
		);
	}

	public function testTooManyAndUnknownArguments(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidLinkException::class . ': Passed more parameters than method SourcePresenter::actionEdit() expects.',
			self::outcome(static fn () => $source->link('edit', [5, 6])),
		);
		self::assertSame(
			'ok: /?foo=bar&id=5&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', [5, 'foo' => 'bar'])),
		);
	}

	public function testMissingArguments(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by SourcePresenter::actionEdit()',
			self::outcome(static fn () => $source->link('edit')),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			self::outcome(static fn () => $source->link('Target:show', [null])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			self::outcome(static fn () => $source->link('Target:show', ['id' => null])),
		);
	}

	public function testThisTakesTheMissingArgumentsFromTheCurrentRequest(): void
	{
		$source = $this->current(new Fixtures\SourcePresenter(), 'Source', ['action' => 'edit', 'id' => '7']);

		self::assertSame(
			'ok: /?id=7&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('this')),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by SourcePresenter::actionEdit()',
			self::outcome(static fn () => $source->link('edit')),
		);
	}

	public function testTheActionMethodIsReadAndTheRenderMethodOnlyWithoutIt(): void
	{
		$source = $this->source();
		// actionShow(int $id) is read; renderShow(string $slug) is not.
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('Target:show', [1])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			self::outcome(static fn () => $source->link('Target:show', ['slug' => 'x'])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::renderView()',
			self::outcome(static fn () => $source->link('Target:view')),
		);
		self::assertSame(
			'ok: /?id=2&action=view&presenter=Target',
			self::outcome(static fn () => $source->link('Target:view', [2])),
		);
	}

	public function testAnActionWithoutAPublicMethodTakesNamedArgumentsOnly(): void
	{
		$source = $this->source();
		$suffix = InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
			? ' TargetPresenter::render%s().'
			: '.';

		self::assertSame(
			InvalidLinkException::class . ": Unable to pass parameters to action 'Target:nomethod', missing corresponding method"
				. sprintf($suffix, 'Nomethod'),
			self::outcome(static fn () => $source->link('Target:nomethod', [1])),
		);
		self::assertSame(
			'ok: /?a=1&action=nomethod&presenter=Target',
			self::outcome(static fn () => $source->link('Target:nomethod', ['a' => 1])),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unable to pass parameters to action 'Target:hidden', missing corresponding method"
				. sprintf($suffix, 'Hidden'),
			self::outcome(static fn () => $source->link('Target:hidden', [1])),
		);
	}

	/**
	 * @return iterable<string, array{string, array<mixed>, string}>
	 */
	public static function provideConversions(): iterable
	{
		yield 'int from numeric string' => ['show', ['5'], 'id=5'];
		yield 'int from integral float' => ['show', [5.0], 'id=5'];
		yield 'int from true' => ['show', [true], 'id=1'];
		yield 'int from false' => ['show', [false], 'id=0'];
		yield 'int from fraction string' => ['show', ['5.5'], 'Argument $id passed to TargetPresenter::actionShow() must be int, string given.'];
		yield 'int from padded string' => ['show', [' 5'], 'Argument $id passed to TargetPresenter::actionShow() must be int, string given.'];
		yield 'int from leading zero' => ['show', ['05'], 'Argument $id passed to TargetPresenter::actionShow() must be int, string given.'];
		yield 'int from exponent' => ['show', ['1e1'], 'Argument $id passed to TargetPresenter::actionShow() must be int, string given.'];
		yield 'int from empty string' => ['show', [''], 'Argument $id passed to TargetPresenter::actionShow() must be int, string given.'];
		yield 'int from array' => ['show', [[1]], 'Argument $id passed to TargetPresenter::actionShow() must be int, array given.'];
		yield 'string from int' => ['name', [5], 'name=5'];
		yield 'string from true' => ['name', [true], 'name=1'];
		yield 'string from float' => ['name', [1.5], 'name=1.5'];
		yield 'string from object' => [
			'name',
			[new stdClass()],
			'Argument $name passed to TargetPresenter::actionName() must be string, stdClass given.',
		];

		yield 'bool from 1' => ['flag', ['1'], 'flag=1'];
		yield 'bool from 0' => ['flag', [0], 'flag=0'];
		yield 'bool from word' => ['flag', ['true'], 'Argument $flag passed to TargetPresenter::actionFlag() must be bool, string given.'];
		yield 'bool from empty string' => ['flag', [''], 'Argument $flag passed to TargetPresenter::actionFlag() must be bool, string given.'];
		yield 'float from string' => ['price', ['1.5'], 'price=1.5'];
		yield 'float from int' => ['price', [1], 'price=1'];
		yield 'float from trailing zero' => [
			'price',
			['1.50'],
			'Argument $price passed to TargetPresenter::actionPrice() must be float, string given.',
		];

		yield 'array from array' => ['list', [[1]], 'ids%5B0%5D=1'];
		yield 'array missing' => ['list', [], ''];
		yield 'array from string' => ['list', ['x'], 'Argument $ids passed to TargetPresenter::actionList() must be array, string given.'];
		yield 'iterable from array' => ['items', [[1]], 'items%5B0%5D=1'];
		yield 'untyped missing' => ['untyped', [], ''];
		yield 'untyped from array' => ['untyped', [[1]], 'Argument $id passed to TargetPresenter::actionUntyped() must be scalar, array given.'];
		yield 'untyped typed by its default' => [
			'untypedDefault',
			['abc'],
			'Argument $id passed to TargetPresenter::actionUntypedDefault() must be int, string given.',
		];

		yield 'value of the default left out' => ['untypedDefault', ['5'], ''];
		yield 'optional left out at default' => ['optional', [1], ''];
		yield 'optional given' => ['optional', [2], 'page=2'];
		yield 'nullable missing' => ['nullable', [], ''];
		yield 'class from string' => [
			'date',
			['2020-01-01'],
			'Argument $date passed to TargetPresenter::actionDate() must be DateTimeInterface, string given.',
		];

		yield 'variadic missing' => ['many', [], 'Missing parameter $ids required by TargetPresenter::actionMany()'];
		yield 'variadic one' => ['many', [1], 'ids=1'];
		yield 'variadic two' => ['many', [1, 2], 'Passed more parameters than method TargetPresenter::actionMany() expects.'];
		yield 'callable from closure' => [
			'call',
			[static function (): void {
			}],
			'Argument $callback passed to TargetPresenter::actionCall() must be callable, Closure given.',
		];

		yield 'callable from name' => [
			'call',
			['strlen'],
			'Argument $callback passed to TargetPresenter::actionCall() must be callable, string given.',
		];
	}

	/**
	 * @param array<mixed> $args
	 *
	 * @dataProvider provideConversions
	 */
	public function testConversion(string $action, array $args, string $expected): void
	{
		$outcome = self::outcome(fn () => $this->source()->link('Target:' . $action, $args));
		$expected = str_contains($expected, ' ')
			? InvalidLinkException::class . ': ' . $expected
			: 'ok: /?' . ($expected === '' ? '' : $expected . '&') . 'action=' . $action . '&presenter=Target';

		if (!InstalledVersionsGuard::satisfies('nette/application', '>=3.2')) {
			// nette/application 3.1 names the type a default value gives by gettype().
			$expected = str_replace(
				'actionUntypedDefault() must be int,',
				'actionUntypedDefault() must be integer,',
				$expected,
			);
		}

		self::assertSame($expected, $outcome);
	}

	public function testObjectsPassTheCheckAndTheRouterDropsThem(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: /?action=date&presenter=Target',
			self::outcome(static fn () => $source->link('Target:date', [new DateTimeImmutable('2020-01-01')])),
		);
		self::assertSame(
			'ok: /?action=untyped&presenter=Target',
			self::outcome(static fn () => $source->link('Target:untyped', [new stdClass()])),
		);
	}

}
