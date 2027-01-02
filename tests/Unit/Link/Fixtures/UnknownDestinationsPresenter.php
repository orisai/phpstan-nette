<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

/**
 * @method string magic()
 */
final class UnknownDestinationsPresenter extends DestinationsPresenter
{

	public const OWN = 'Missing:own';

	/**
	 * @param class-string<self> $class
	 */
	public function unknown(bool $flag, string $name, string $class): void
	{
		$this->link($this->ofParent());
		$this->link($this->declared());
		$this->link($this->looped($flag));
		$this->link($this->lateConstant());
		$this->link($this->valueOfObject());
		$this->link($this->valueOfString());
		$this->link($this->begun($name));
		$this->link($this->sometimes($flag));
		$this->link($this->named($name));
		$this->link($this->jumping($flag));
		$this->link($this->$name());
		$this->link($class::made(true));
		$this->link($this->ofUnknownClass());
		$this->link($this->magic());
		$this->link($this->sameLine());
		$this->link($this->variadic('Missing:show'));
	}

	private function ofParent(): string
	{
		return parent::open();
	}

	private function declared(): string
	{
		return $this->typed();
	}

	/**
	 * @return 'Missing:show'|'Target:list'
	 */
	private function typed(): string
	{
		return 'Target:list';
	}

	private function looped(bool $flag): string
	{
		$target = 'Target:list';
		while ($flag) {
			$target = $flag ? $target : 'Missing:show';
		}

		return $target;
	}

	private function lateConstant(): string
	{
		return static::OWN;
	}

	private function valueOfObject(): string
	{
		return $this->value;
	}

	private function valueOfString(): string
	{
		return (self::OWN)->value;
	}

	private function begun(string $name): string
	{
		return 'Missing:' . $name;
	}

	private function sometimes(bool $flag): string
	{
		if ($flag) {
			$target = 'Missing:show';
		}

		return $target;
	}

	private function named(string $name): string
	{
		return $$name;
	}

	private function jumping(bool $flag): string
	{
		$target = 'Missing:show';
		if ($flag) {
			goto end;
		}

		end:

		return $target;
	}

	private function ofUnknownClass(): string
	{
		return NoSuchClass::destination();
	}

	private function sameLine(): string { return 'Missing:a'; } private function onTheSameLine(): string { return 'Missing:b'; }

	/**
	 * @param 'Missing:show' ...$targets
	 */
	private function variadic(string ...$targets): string
	{
		return $targets;
	}

}
