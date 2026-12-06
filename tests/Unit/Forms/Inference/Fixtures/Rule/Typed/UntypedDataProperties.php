<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;
use stdClass;

final class UntypedDataProperties extends Control
{

	private $items = [];

	private $labels;

	private $rows;

	private $sorted = [];

	private $service;

	private $plain;

	/**
	 * @param array<string, string> $rows
	 */
	public function __construct(array $rows, stdClass $service)
	{
		$this->rows = $rows;
		$this->service = $service;
	}

	public function fill(string $label, $untyped): void
	{
		$this->labels[] = $label;
		$this->labels['x'] = 'y';
		$this->plain = $untyped;
		$this->plain .= 'x';
		sort($this->sorted);
		$this->items = array_merge($this->items, ['a']);
	}

	public function drop(): void
	{
		unset($this->items['form'], $this->labels['form'], $this->rows['form'], $this->sorted['form']);
		unset($this->service['form'], $this->plain['form'], $this->labels['x']['form']);
		$labels = $this->labels;
		unset($labels['form']);
	}

}
