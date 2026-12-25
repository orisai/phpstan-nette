<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\Container as ComponentContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsAddedAhead;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCreatedWhenRead;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsRefusedWhenRead;
use TypeError;
use function array_map;

/**
 * An existence check of a row asks createComponent() for a row the replicator lacks, so the check of one creating it
 * always finds it.
 */
final class CreatedRowRuntimeParityTest extends TestCase
{

	use VersionGroupGate;

	/**
	 * @return iterable<string, array{callable(callable(Container): void): (Container|Multiplier<Container>), string, bool, bool}>
	 */
	public static function dataContainers(): iterable
	{
		$kdyby = static fn (callable $factory): Container => new KdybyReplicatorContainer($factory);

		yield 'kdyby' => [$kdyby, '0', true, true];
		yield 'kdyby, a name not decimal' => [$kdyby, 'first', true, true];
		yield 'kdyby, an invalid name' => [$kdyby, 'no.pe', false, false];
		yield 'kdyby, a negative number' => [$kdyby, '-1', false, false];

		yield 'an override in a subclass' => [
			static fn (callable $factory): Container => new RowsCreatedWhenRead($factory),
			'0',
			true,
			true,
		];

		$refused = static fn (callable $factory): Container => new RowsRefusedWhenRead($factory);

		yield 'an override refusing the name' => [$refused, '9', false, false];
		yield 'an override refusing another name' => [$refused, '0', true, true];

		yield 'no override' => [
			static fn (callable $factory): Container => new RowsAddedAhead($factory),
			'0',
			false,
			false,
		];

		yield 'a multiplier' => [
			static fn (callable $factory): Multiplier => new Multiplier(static function () use ($factory): Container {
				$row = new Container();
				$factory($row);

				return $row;
			}),
			'0',
			true,
			true,
		];
	}

	/**
	 * @param callable(callable(Container): void): (Container|Multiplier<Container>) $create
	 *
	 * @dataProvider dataContainers
	 */
	public function testTheChecksOfARow(callable $create, string $name, bool $row, bool $field): void
	{
		$checks = [
			'isset' => static fn ($rows): bool => isset($rows[$name]),
			// @phpstan-ignore empty.notAllowed
			'empty' => static fn ($rows): bool => !empty($rows[$name]),
			'coalesce' => static fn ($rows): bool => ($rows[$name] ?? null) !== null,
			'offsetExists' => static fn ($rows): bool => $rows->offsetExists($name),
			'isset twice' => static fn ($rows): bool => isset($rows[$name]) && isset($rows[$name]),
			'removed' => static function ($rows) use ($name): bool {
				unset($rows[$name]);

				return isset($rows[$name]);
			},
		];
		$below = [
			'isset' => static fn ($rows): bool => isset($rows[$name]['name']),
			// @phpstan-ignore empty.notAllowed
			'empty' => static fn ($rows): bool => !empty($rows[$name]['name']),
			'coalesce' => static fn ($rows): bool => ($rows[$name]['name'] ?? null) !== null,
		];
		$missing = [
			'isset' => static fn ($rows): bool => isset($rows[$name]['nope']),
			// @phpstan-ignore empty.notAllowed
			'empty' => static fn ($rows): bool => !empty($rows[$name]['nope']),
			'coalesce' => static fn ($rows): bool => ($rows[$name]['nope'] ?? null) !== null,
		];

		foreach ([[$checks, $row], [$below, $field], [$missing, false]] as [$constructs, $expected]) {
			self::assertSame(
				array_map(static fn (): bool => $expected, $constructs),
				array_map(static fn (callable $check): bool => $check(self::rows($create)), $constructs),
			);
		}
	}

	/**
	 * A factory giving null: createComponent() of nette/application declaring no null in its return type throws, a later
	 * one leaves the name free. The names createComponent() is never asked for are the same on both.
	 */
	public function testTheChecksOfAMultiplierWhoseFactoryGivesNull(): void
	{
		$type = (new ReflectionMethod(Multiplier::class, 'createComponent'))->getReturnType();
		$checks = [
			static fn (Multiplier $rows): bool => isset($rows['5']),
			// @phpstan-ignore empty.notAllowed
			static fn (Multiplier $rows): bool => !empty($rows['5']),
			static fn (Multiplier $rows): bool => ($rows['5'] ?? null) !== null,
			// @phpstan-ignore method.alreadyNarrowedType
			static fn (Multiplier $rows): bool => $rows->offsetExists('5'),
			static fn (Multiplier $rows): bool => isset($rows['5']['name']),
		];
		foreach ($checks as $check) {
			$rows = new Multiplier(static fn (): ?Container => null);
			self::assertFalse(isset($rows['no.pe']));
			if ($type !== null && !$type->allowsNull()) {
				try {
					$check($rows);
					self::fail('The check has to throw.');
				} catch (TypeError $error) {
					self::assertStringContainsString('createComponent()', $error->getMessage());
				}

				continue;
			}

			self::assertFalse($check($rows));
		}
	}

	/** A form's replicator answers as one no form holds */
	public function testTheCheckOfARowInAForm(): void
	{
		$form = new Form();
		$form['rows'] = new KdybyReplicatorContainer(static function (Container $row): void {
			$row->addText('name');
		});
		$rows = $form['rows'];
		self::assertNotContains('0', self::names($rows));
		self::assertTrue($form->offsetExists('rows-0'));
		self::assertSame(['0'], self::names($rows));
	}

	/**
	 * @param callable(callable(Container): void): (Container|Multiplier<Container>) $create
	 * @return Container|Multiplier<Container>
	 */
	private static function rows(callable $create)
	{
		return $create(static function (Container $row): void {
			$row->addText('name');
		});
	}

	/**
	 * @return list<string>
	 */
	private static function names(ComponentContainer $container): array
	{
		$names = [];
		foreach ($container->getComponents() as $name => $_) {
			$names[] = (string) $name;
		}

		return $names;
	}

}
