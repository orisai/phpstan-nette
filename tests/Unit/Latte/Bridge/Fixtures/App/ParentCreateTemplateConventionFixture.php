<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\LegacyBaseControlReplica;
use function assert;

/**
 * A createTemplate() override calling parent::createTemplate() into a local, then calling setFile() and writing dynamic
 * properties on that local.
 */
final class ParentCreateTemplateConventionFixture extends LegacyBaseControlReplica
{

	public function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof Template);
		$template->setFile($this->getTemplateFilePath());
		$template->currency = 'CZK';

		return $template;
	}

	private function getTemplateFilePath(): string
	{
		return __DIR__ . '/parent-convention.latte';
	}

}
