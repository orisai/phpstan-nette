<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Multiplier;

use Nette\Application\UI\Control;
use Nette\Application\UI\Multiplier;

final class LocalChecksControl extends Control
{

	public function checked(bool $some): void
	{
		$rows = $this['nullable'];
		$rows = $this['rows'];
		if ($some) {
			if (isset($rows[5])) {}
		}
		if (isset($rows[5])) {}
		$read = $this->getComponent('rows');
		if (isset($read[5])) {}
		$asked = $this->getComponent('rows', false);
		if (isset($asked[5])) {}
	}

	public function notJudged(bool $some, string $name): void
	{
		$nullable = $this['nullable'];
		if (isset($nullable[5])) {}
		$either = $this['rows'];
		if ($some) {
			$either = $this['nullable'];
		}
		if (isset($either[5])) {}
		/** @var 'rows' $name */
		$named = $this[$name];
		$name = 'nullable';
		if (isset($named[5])) {}
		[$listed] = [$this['rows']];
		if (isset($listed[5])) {}
		$closed = $this['rows'];
		$check = static function () use ($closed): void {
			if (isset($closed[5])) {}
		};
		$check();
		if (isset($closed['5-detail'], $closed['no.pe'])) {}
	}

	/**
	 * @param Multiplier<MultiplierRow> $rows
	 */
	public function replaced(Multiplier $rows): void
	{
		unset($this['rows']);
		$this->addComponent($rows, 'rows');
		$replaced = $this['rows'];
		if (isset($replaced[5])) {}
	}

	protected function createComponentRows(): Multiplier
	{
		return new Multiplier(static fn (): MultiplierRow => new MultiplierRow());
	}

	protected function createComponentNullable(): Multiplier
	{
		return new Multiplier(static fn (string $name): ?MultiplierRow => $name === '5' ? null : new MultiplierRow());
	}

}
