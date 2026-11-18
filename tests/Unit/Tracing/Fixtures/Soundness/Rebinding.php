<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use Closure;

final class Rebinding
{

	public function boundToThis(): void
	{
		$traced = new Traced();
		Closure::bind(function () use ($traced): void {
			mark('boundToThis', $traced);
		}, $this, self::class);
	}

	public function boundToAnother(): void
	{
		$traced = new Traced();
		$other = new Traced();
		Closure::bind(function () use ($traced): void {
			mark('boundToAnother', $traced);
		}, $other, Traced::class);
	}

	public function scoped(): void
	{
		$traced = new Traced();
		$this->withScope(function () use ($traced): void {
			mark('scoped', $traced);
		});
	}

	public function plain(): void
	{
		$traced = new Traced();
		$this->run(function () use ($traced): void {
			mark('plain', $traced);
		});
	}

	/**
	 * @param-closure-this Traced $callback
	 */
	private function withScope(Closure $callback): void
	{
	}

	private function run(Closure $callback): void
	{
	}

}
