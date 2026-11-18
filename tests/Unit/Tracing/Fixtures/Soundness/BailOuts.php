<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use Fiber;
use LogicException;
use function count;

final class BailOuts
{

	public bool $flag = false;

	public function nestedThrow(): void
	{
		$value = $this->flag ? 1 : throw new LogicException();
		mark('afterThrow');
	}

	public function nestedExit(): void
	{
		$this->flag or exit();
		mark('afterExit');
	}

	public function fiber(): void
	{
		$traced = new Traced();
		$fiber = new Fiber(function () use ($traced): void {
			mark('inFiber', $traced);
		});
		$fiber->start();
	}

	public function stringConversion(): void
	{
		$holder = new MagicHolder(new Traced());
		$string = (string) $holder;
		$concatenated = 'x' . $holder;
	}

	public function counted(): void
	{
		$holder = new MagicHolder(new Traced());
		$count = count($holder);
	}

	public function iterated(): void
	{
		$holder = new MagicHolder(new Traced());
		foreach ($holder as $item) {
		}
	}

	public function arrayAccess(): void
	{
		$holder = new MagicHolder(new Traced());
		$holder['k'] = 1;
		$value = $holder['k'];
		$exists = isset($holder['k']);
		unset($holder['k']);
	}

	public function magicProperties(): void
	{
		$holder = new MagicHolder(new Traced());
		$holder->undeclared = 1;
		$value = $holder->other;
		$set = isset($holder->other);
		$holder->undeclaredMethod();
	}

}
