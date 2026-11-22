<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 * @property-read string $heading
 * @property string $note
 */
final class OverriddenGetterControl extends Control
{

	public function getHeading(): string
	{
		$this->template->fromGetter = 1;

		return 'Heading';
	}

	public function setNote(string $note): void
	{
		$this->template->fromSetter = $note;
	}

	public function render(): void
	{
		$this->template->heading = $this->heading;
		$this->note = 'n';
		$this->template->render(__DIR__ . '/../Precision/precision.latte');
	}

}
