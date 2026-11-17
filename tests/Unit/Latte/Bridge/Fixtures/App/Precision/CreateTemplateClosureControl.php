<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

final class CreateTemplateClosureControl extends Control
{

	/** @var callable */
	public $markCallback;

	public function render(): void
	{
		$this->template->render(__DIR__ . '/precision.latte');
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		$template->getLatte()->addFilter('number', fn ($number, $decimal = null) => $this->number($number, $decimal));
		$template->getLatte()->addFilter('czDate', fn ($value) => (string) $value);
		$template->countMark = $this->markCallback;
		$template->getLatte()->addFilter('smile', [$this, 'getSmileGrade']);

		return $template;
	}

	/**
	 * @param mixed $number
	 * @param mixed $decimal
	 */
	public function number($number, $decimal): string
	{
		return (string) $number;
	}

	public function getSmileGrade(int $grade): string
	{
		return (string) $grade;
	}

}
