<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
use OriPhpstan\Nette\LatteForms\TagChecks;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_map;

final class TagChecksTest extends BaseTestCase
{

	/** The calls of {label} tags carry the line of the tag after them: they are told apart by their order. */
	public function testLabelsAreMatchedByTheirOrder(): void
	{
		$first = new ControlReference(ControlReference::KIND_LABEL, 'first', [], 2, false);
		$second = new ControlReference(ControlReference::KIND_LABEL, 'first', [], 5, false);
		$checks = TagChecks::of(
			[
				['a.latte', 6, true, 'first', [], [], null, 0],
				['a.latte', 3, true, 'first', [['control', ['form', 'first']]], [['$this->on', '$control->on']], null, 0],
			],
			[[$second, $first]],
		);

		self::assertSame([['base' => 'renderer', 'path' => ['form', 'first']]], self::proofs($checks, $first));
		self::assertSame(['$this->on' => '$control->on'], $checks->conditionsOf($first));
		self::assertSame([], self::proofs($checks, $second));
		self::assertSame([], $checks->conditionsOf($second));
	}

	public function testLabelsOfAnotherCountProveNothing(): void
	{
		$reference = new ControlReference(ControlReference::KIND_LABEL, 'first', [], 2, false);
		$checks = TagChecks::of(
			[
				['a.latte', 3, true, 'first', [['control', ['form', 'first']]], [], null, 0],
				['a.latte', 6, true, 'first', [['control', ['form', 'first']]], [], null, 0],
			],
			[[$reference]],
		);

		self::assertSame([], self::proofs($checks, $reference));
	}

	/**
	 * @return list<array{base: string, path: list<string>}>
	 */
	private static function proofs(TagChecks $checks, ControlReference $reference): array
	{
		return array_map(static fn (ExistenceProof $proof): array => $proof->toArray(), $checks->proofsOf($reference));
	}

}
