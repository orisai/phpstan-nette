<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

final class CreateTemplateCallsControl extends Control
{

	public int $formId = 1;

	public int $projectId = 1;

	public PrecisionFacade $projectFacade;

	/** @var mixed */
	public $untyped;

	public function render(): void
	{
		$this->template->render();
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		$template->setFile(__DIR__ . '/precision.latte');
		$files = $this->getFiles();
		$template->files = $files[$this->formId];
		$template->projectId = $this->projectId;
		$template->projectEntity = $this->projectFacade->getProject($this->projectId);
		$template->formId = $this->formId;
		$template->upload = $this->untyped->upload();

		return $template;
	}

	/**
	 * @return array<int, list<string>>
	 */
	private function getFiles(): array
	{
		return [];
	}

}
