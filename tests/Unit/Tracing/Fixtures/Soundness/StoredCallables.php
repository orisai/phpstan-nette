<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class StoredCallables
{

	/** @var mixed */
	public static $kept;

	/** @var mixed */
	public $own;

	/**
	 * @param mixed $condition
	 */
	public function intoAnUntrackedObject(object $unknown, $condition): void
	{
		$traced = new Traced();
		$unknown->callback = function () use ($traced, $condition): void {
			$condition(1);
			mark('stored', $traced);
		};
	}

	public function intoAStatic(): void
	{
		$traced = new Traced();
		self::$kept = function () use ($traced): void {
			mark('static', $traced);
		};
	}

	public function byReference(object $unknown): void
	{
		$traced = new Traced();
		$unknown->callback = function () use (&$traced): void {
			mark('byReference', $traced);
		};
	}

	public function unreadable(object $unknown): void
	{
		$traced = new Traced();
		$unknown->callback = [$traced, 'unknown'];
	}

	public function ownProperty(): void
	{
		$traced = new Traced();
		$this->own = function () use ($traced): void {
			mark('own', $traced);
		};
	}

}
