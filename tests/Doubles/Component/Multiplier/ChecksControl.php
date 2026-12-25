<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Multiplier;

use Nette\Application\UI\Control;
use Nette\Application\UI\Multiplier;

class ChecksControl extends Control
{

	public function __construct(bool $some)
	{
		$this->addComponent(new Multiplier(static fn (): Control => new MultiplierRow()), 'built');
		if ($some) {
			$this->addComponent(new Multiplier(static fn (): Control => new MultiplierRow()), 'some');
		}
	}

	public function checked(): void
	{
		if (isset($this['rows'][5])) {}
		if (empty($this['rows'][5])) {}
		$this['rows'][5] ?? null;
		if ($this['rows']->offsetExists('5')) {}
		if (isset($this['rows']['name'], $this['built'][5])) {}
		if (isset($this->getComponent('rows')[5])) {}
	}

	public function notJudged(string $name): void
	{
		if (isset($this['some'][5])) {}
		if (isset($this['rows'][$name])) {}
		if (isset($this['rows']['no.pe'])) {}
		if (isset($this['rows-5'])) {}
		if (isset($this['rows']['5-detail'])) {}
		if (isset($this[$name][5])) {}
	}

	public function ofLocals(ChecksControl $other, ?ChecksControl $none): void
	{
		$rows = new Multiplier(static fn (): MultiplierRow => new MultiplierRow());
		if (isset($rows[5])) {}
		if (isset($other['rows'][5])) {}
		if (isset($none['rows'][5])) {}
		if (isset($rows[5]['detail'])) {}
		$nullable = new Multiplier(static fn (string $name): ?MultiplierRow => $name === '5' ? null : new MultiplierRow());
		if (isset($nullable[5])) {}
		if (isset($nullable[5]['detail'])) {}
		if (isset($nullable[$other->getName()]['detail'])) {}
	}

	/**
	 * @param Multiplier<MultiplierRow> $rows
	 */
	public function replaced(Multiplier $rows): void
	{
		$this->addComponent($rows, 'rows');
		if (isset($this['rows'][5])) {}
	}

	protected function createComponentRows(): Multiplier
	{
		return new Multiplier(static fn (): Control => new MultiplierRow());
	}

}
