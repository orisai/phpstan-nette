<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Multiplier;

use Closure;
use Nette\Application\UI\Control;
use Nette\Application\UI\Multiplier;
use RuntimeException;
use function rand;

final class FactoriesControl extends Control
{

	private MultiplierRowFactory $rows;

	public function __construct(MultiplierRowFactory $rows)
	{
		$this->rows = $rows;
	}

	public function neverNull(): void
	{
		if (isset($this['arrow'][5])) {}
		if (isset($this['declared'][5])) {}
		if (isset($this['returned'][5])) {}
		if (isset($this['branches'][5])) {}
		if (isset($this['chosen'][5])) {}
		if (isset($this['injected'][5])) {}
		if (isset($this['annotated'][5])) {}
		if (isset($this['method'][5])) {}
		if (isset($this['callable'][5])) {}
		if (isset($this['united'][5])) {}
		if (isset($this['replaced'][5])) {}
	}

	public function mayBeNull(): void
	{
		if (isset($this['nullable'][5])) {}
		if (isset($this['found'][5])) {}
		if (isset($this['foundByMethod'][5])) {}
		if (isset($this['empty'][5])) {}
		if (isset($this['fallsOff'][5])) {}
		if (isset($this['someBranch'][5])) {}
		if (isset($this['someLocal'][5])) {}
		if (isset($this['overwritten'][5])) {}
		if (isset($this['byReference'][5])) {}
		if (isset($this['copied'][5])) {}
		if (isset($this['generator'][5])) {}
		if (isset($this['given'][5])) {}
		if (isset($this['twoFactories'][5])) {}
	}

	protected function createComponentArrow(): Multiplier
	{
		return new Multiplier(static fn (): Control => new MultiplierRow());
	}

	protected function createComponentDeclared(): Multiplier
	{
		return new Multiplier(function (string $name): Control {
			return $this->rows->find($name) ?? new MultiplierRow();
		});
	}

	protected function createComponentReturned(): Multiplier
	{
		return new Multiplier(static function () {
			$row = new MultiplierRow();
			$row->setUp();
			$row->onAnchor[] = static function () use ($row): void {
				$row->setUp();
			};
			$row->onAnchor[] = static fn () => $row->setUp();

			return $row;
		});
	}

	protected function createComponentBranches(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			if ($name === '1') {
				return clone new MultiplierRow();
			} elseif ($name === '2') {
				return $row = new MultiplierRow();
			} else {
				throw new RuntimeException();
			}
		});
	}

	protected function createComponentChosen(): Multiplier
	{
		return new Multiplier(static fn (string $name) => $name === '1' ? new MultiplierRow() : new MultiplierRow());
	}

	protected function createComponentInjected(): Multiplier
	{
		return new Multiplier(fn () => $this->rows->create());
	}

	protected function createComponentAnnotated(): Multiplier
	{
		return new Multiplier(fn () => $this->rows->annotated());
	}

	protected function createComponentMethod(): Multiplier
	{
		return new Multiplier([$this, 'createRow']);
	}

	protected function createComponentCallable(): Multiplier
	{
		return new Multiplier(Closure::fromCallable([$this, 'createRow']));
	}

	protected function createComponentUnited(): Multiplier
	{
		return new Multiplier(function () {
			$row = $this->createRow();

			return $row;
		});
	}

	protected function createComponentNullable(): Multiplier
	{
		return new Multiplier(fn (string $name): ?Control => $this->rows->find($name));
	}

	protected function createComponentReplaced(): Multiplier
	{
		return new Multiplier(fn (string $name) => $this->rows->find($name) ?? new MultiplierRow());
	}

	protected function createComponentFound(): Multiplier
	{
		return new Multiplier(fn (string $name) => $this->rows->find($name));
	}

	protected function createComponentFoundByMethod(): Multiplier
	{
		return new Multiplier([$this, 'findRow']);
	}

	protected function createComponentEmpty(): Multiplier
	{
		return new Multiplier(static function () {
			return;
		});
	}

	protected function createComponentFallsOff(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			if ($name === '1') {
				return new MultiplierRow();
			}
		});
	}

	protected function createComponentSomeBranch(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			if ($name === '1') {
				return null;
			}

			return new MultiplierRow();
		});
	}

	protected function createComponentSomeLocal(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			if ($name === '1') {
				$row = new MultiplierRow();
			}

			return $row;
		});
	}

	protected function createComponentOverwritten(): Multiplier
	{
		return new Multiplier(static function (string $name) {
			$row = new MultiplierRow();
			if ($name === '1') {
				$row = null;
			}

			return $row;
		});
	}

	protected function createComponentByReference(): Multiplier
	{
		return new Multiplier(function () {
			$row = new MultiplierRow();
			$this->replace($row);

			return $row;
		});
	}

	protected function createComponentCopied(): Multiplier
	{
		return new Multiplier(static function () {
			$first = new MultiplierRow();
			$row = $first;

			return $row;
		});
	}

	protected function createComponentGenerator(): Multiplier
	{
		return new Multiplier(static function () {
			yield 1;

			return new MultiplierRow();
		});
	}

	protected function createComponentGiven(): Multiplier
	{
		$factory = static fn (): Control => new MultiplierRow();

		return new Multiplier($factory);
	}

	protected function createComponentTwoFactories(): Multiplier
	{
		if (rand(0, 1) === 1) {
			return new Multiplier(static fn (): ?Control => null);
		}

		return new Multiplier(static fn (): Control => new MultiplierRow());
	}

	protected function createComponentChosenOrNull(): Multiplier
	{
		return new Multiplier(static fn (string $name) => $name === '1' ? new MultiplierRow() : null);
	}

	protected function createComponentReplacedByNull(): Multiplier
	{
		return new Multiplier(fn (string $name) => $this->rows->find($name) ?? null);
	}

	protected function createComponentNothing(): Multiplier
	{
		return new Multiplier(static function () {
		});
	}

	protected function createComponentEndsInAssignment(): Multiplier
	{
		return new Multiplier(static function () {
			$row = new MultiplierRow();
		});
	}

	protected function createComponentUntyped(): Multiplier
	{
		return new Multiplier([$this, 'untypedRow']);
	}

	protected function createComponentUnpacked(): Multiplier
	{
		return new Multiplier(...[static fn (): Control => new MultiplierRow()]);
	}

	protected function createComponentNamedFunction(): Multiplier
	{
		return new Multiplier('createRow');
	}

	protected function createComponentOfLocal(): Multiplier
	{
		$rows = $this->rows;

		return new Multiplier([$rows, 'create']);
	}

	protected function createComponentUndefined(): Multiplier
	{
		return new Multiplier([$this, 'undefinedRow']);
	}

	public function untypedRow()
	{
		return $this->rows->find('1');
	}

	public function createRow(): MultiplierRow
	{
		return new MultiplierRow();
	}

	public function findRow(string $name): ?MultiplierRow
	{
		return $this->rows->find($name);
	}

	private function replace(?MultiplierRow &$row): void
	{
		$row = null;
	}

}
