<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use function compact;
use function extract;
use function func_get_args;

final class ScopeReach
{

	public function included(): void
	{
		$traced = new Traced();
		include __DIR__ . '/included.php';
	}

	public function evaluated(): void
	{
		$traced = new Traced();
		eval('');
	}

	public function extracted(): void
	{
		extract(['traced' => new Traced()]);
	}

	public function compacted(): void
	{
		$traced = new Traced();
		$all = compact('traced');
	}

	public function variableVariable(string $name): void
	{
		$traced = new Traced();
		$$name->value = 1;
	}

	public function clonedHolder(): void
	{
		$holder = new Holder(new Traced());
		$clone = clone $holder;
		mark('cloneHolds', $clone->held);
	}

	public function destructuredLiteral(): void
	{
		foreach ([[new Traced(), 1]] as [$traced, $other]) {
			mark('destructured', $traced);
		}
	}

	public function extraArgument(): void
	{
		$this->noParameters(new Traced());
	}

	private function noParameters(): void
	{
		$arguments = func_get_args();
	}

}
