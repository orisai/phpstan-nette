<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Candidates;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class CandidatesOddStatementsControl extends Control
{

	private const TemplateClass = DefaultTemplate::class;

	/** @var class-string<self> */
	public string $class = self::class;

	public static function create(): self
	{
		return new self();
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate(self::TemplateClass);
		echo 'created';
		self::create();
		$this->class::create();

		return $template;
	}

}
