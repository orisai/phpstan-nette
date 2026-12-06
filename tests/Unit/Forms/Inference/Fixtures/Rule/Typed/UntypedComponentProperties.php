<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class UntypedComponentProperties extends Control
{

	private $created;

	private $typed;

	private $elements = [];

	private $pushed = [];

	private $referenced;

	private $tree;

	public function init(Control $control): void
	{
		$this->created = new Holding();
		$this->typed = $control;
		$this->elements[] = $control;
		array_push($this->pushed, $control);
		$this->fillByReference($this->referenced);
	}

	/**
	 * @param __recursive<array<string, string|Holding|__recursion>> $tree
	 */
	public function keep(array $tree): void
	{
		$this->tree = $tree;
	}

	public function drop(): void
	{
		unset($this->elements['form']);
		unset($this->created['form']);
		unset($this->typed['form']);
		$element = $this->elements[0];
		unset($element['form']);
		unset($this->elements[0]['form']);
		$pushed = $this->pushed[0];
		unset($pushed['form']);
		unset($this->referenced['form']);
		$node = $this->tree['a']['b'];
		unset($node['form']);
	}

	private function fillByReference(&$target): void
	{
		$target = [];
	}

}

class UntypedOpenProperties extends Control
{

	protected $items = [];

	public $public = [];

	public function drop(): void
	{
		unset($this->items['form'], $this->public['form']);
	}

}

final class UntypedDynamicProperty extends Control
{

	private $items = [];

	public function set(string $name, string $value): void
	{
		$this->$name = $value;
	}

	public function drop(): void
	{
		unset($this->items['form']);
	}

}
