<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Bridges\ApplicationLatte\Template;

final class PrecisionAttachmentsControl extends PrecisionContentControl
{

	public int $formId = 1;

	public int $projectId = 1;

	public PrecisionFacade $projectFacade;

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		$files = $this->getFiles();
		$template->files = $files[$this->formId];
		$template->projectId = $this->projectId;
		$template->projectEntity = $this->projectFacade->getProject($this->projectId);
		$template->formId = $this->formId;
		$template->thumbnailUrl = fn (int $fileId): string => (string) $fileId;

		return $template;
	}

	protected function source(): string
	{
		return 'x';
	}

	/**
	 * @return array<int, list<string>>
	 */
	private function getFiles(): array
	{
		return [];
	}

}
