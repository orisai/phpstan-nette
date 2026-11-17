<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use ArrayObject;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideColumn;
use function assert;
use function settype;

/**
 * @property-read Template $template
 */
final class PrecisionIdentityControl extends Control
{

	public static ?Template $kept = null;

	/** @var list<OutsideColumn> */
	private array $columns = [];

	public function renderAlias(): void
	{
		$template = $this->template;
		$alias = $template;
		$alias->aliased = 1;
		$alias->addFilter('aliased', static fn (string $value): string => $value);
		$template->render(__DIR__ . '/identity/alias.latte');
	}

	public function renderRendererAlias(): void
	{
		$control = $this;
		$control->template->throughRenderer = 1;
		$this->template->render(__DIR__ . '/identity/renderer.latte');
	}

	public function renderReturned(): void
	{
		$template = $this->buildTemplate();
		$template->afterReturn = 1;
		$template->render(__DIR__ . '/identity/returned.latte');
	}

	public function renderReturnedOwn(): void
	{
		$this->ownTemplate()->fromHelper = 1;
		$this->template->render(__DIR__ . '/identity/own.latte');
	}

	public function renderRecursive(): void
	{
		$this->fill($this->template, 3);
		$this->template->render(__DIR__ . '/identity/recursive.latte');
	}

	/**
	 * @param list<int> $rows
	 */
	public function renderCarried(array $rows): void
	{
		$previous = null;
		foreach ($rows as $row) {
			if ($previous !== null) {
				$previous->carried = $row;
			}

			$previous = $this->template;
		}

		$this->template->render(__DIR__ . '/identity/carried.latte');
	}

	public function renderGrid(): void
	{
		$first = new OutsideColumn($this, 'first');
		$second = new OutsideColumn($this, 'second');
		$first->link($second);
		$first->render();
		$this->template->render(__DIR__ . '/identity/grid.latte');
	}

	public function renderGridKept(): void
	{
		$this->columns[] = new OutsideColumn($this, 'kept');
		$this->template->render(__DIR__ . '/identity/kept.latte');
	}

	public function renderUnreadableHolder(): void
	{
		$holder = new ArrayObject([$this->template]);
		$holder->count();
		$this->template->render(__DIR__ . '/identity/unreadable.latte');
	}

	public function renderStatic(): void
	{
		self::$kept = $this->template;
		$this->template->render(__DIR__ . '/identity/static.latte');
	}

	public function renderByReference(): void
	{
		$template = $this->template;
		settype($template, 'object');
		$this->template->render(__DIR__ . '/identity/reference.latte');
	}

	private function buildTemplate(): Template
	{
		$template = $this->createTemplate();
		assert($template instanceof Template);
		$template->built = 1;

		return $template;
	}

	private function ownTemplate(): Template
	{
		return $this->template;
	}

	private function fill(Template $template, int $depth): void
	{
		$template->depth = $depth;
		if ($depth > 0) {
			$this->fill($template, $depth - 1);
		}
	}

}
