<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function extract;

/**
 * @property-read Template $template
 */
final class TypedLocalsControl extends Control
{

	public function renderDeclaredLater(): void
	{
		$this->template->declaredLater = 1;
		$renderer = new TypedFirstRenderer();
		$renderer->go($this->template);
		/** @var TypedSecondRenderer $renderer */
		$renderer = self::other();
	}

	public function renderCaught(): void
	{
		$this->template->caught = 1;
		$renderer = new TypedFirstRenderer();
		try {
			self::fail();
		} catch (TypedCaughtRenderer $renderer) {
		}

		$renderer->go($this->template);
	}

	public function renderExtracted(): void
	{
		$this->template->extracted = 1;
		$renderer = new TypedFirstRenderer();
		extract(['renderer' => new TypedSecondRenderer()]);
		$renderer->go($this->template);
	}

	private static function other(): object
	{
		return new TypedSecondRenderer();
	}

	private static function fail(): void
	{
		throw new TypedCaughtRenderer();
	}

}
