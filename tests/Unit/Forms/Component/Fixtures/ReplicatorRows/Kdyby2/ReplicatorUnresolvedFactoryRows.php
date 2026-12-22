<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby2;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use function PHPStan\dumpType;

interface UnresolvedRowBuilder
{

	public function fill(Container $row): void;

}

// A replicator whose row factory the trace cannot resolve has open rows, never missing ones: a row factory in a
// property, a parameter, a non-constant callable and a method of an interface.
final class ReplicatorUnresolvedFactoryRows extends Control
{

	/** @var callable(Container): void */
	private $rowFactory;

	private UnresolvedRowBuilder $builder;

	/**
	 * @param callable(Container): void $rowFactory
	 */
	public function __construct(callable $rowFactory, UnresolvedRowBuilder $builder)
	{
		$this->rowFactory = $rowFactory;
		$this->builder = $builder;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form['rows'] = new Replicator($this->rowFactory, 1);
		$rows = new Replicator([$this->builder, 'fill']);
		$rows->addSubmit('add');
		$form['built'] = $rows;

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['rows']); // => array<int|string, Nette\Forms\Container{…+unknown(unresolved_row_factory)}>
		dumpType( // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
			$this['form']['rows'][0], // !! Form component '0' may not exist.
		);
		dumpType( // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
			$this['form']['rows']['anything'], // !! Form component 'anything' may not exist.
		);
		$row = $this['form']['rows'][0]; // !! Form component '0' may not exist.
		$name = $row['name']; // !! Form component 'name' may not exist.
		dumpType($name); // => Nette\ComponentModel\IComponent
		dumpType( // => Nette\Forms\Controls\TextInput
			$this['form']['rows'][0]->addText('name'), // !! Form component '0' may not exist.
		);
		foreach ($this['form']['rows']->getContainers() as $row) {
			dumpType($row); // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
		}

		dumpType( // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
			$this['form']['built'][0], // !! Form component '0' may not exist.
		);
		dumpType($this['form']['built']['add']); // => Nette\Forms\Controls\SubmitButton
	}

	public function local(callable $factory, string $method): void
	{
		$rows = new Replicator($factory);
		$form = new Form();
		$form['rows'] = $rows;
		dumpType( // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
			$form['rows'][0], // !! Form component '0' may not exist.
		);
		$form['other'] = new Replicator([$this, $method]); // !! Parameter #1 $factory of class Kdyby\Replicator\Container constructor expects callable(): mixed, array{$this(Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby2\ReplicatorUnresolvedFactoryRows), string} given.
		dumpType( // => Nette\Forms\Container{…+unknown(unresolved_row_factory)}
			$form['other'][0], // !! Form component '0' may not exist.
		);
	}

}
