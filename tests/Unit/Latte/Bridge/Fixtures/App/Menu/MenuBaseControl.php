<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Menu;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use ReflectionClass;
use function assert;
use function dirname;
use function lcfirst;

/**
 * @property-read BridgeTemplate $template
 */
abstract class MenuBaseControl extends Control
{

	public function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof BridgeTemplate);
		$template->setFile($this->getTemplateFilePath());

		return $template;
	}

	protected function getTemplateFilePath(): string
	{
		$reflector = new ReflectionClass($this);

		return dirname((string) $reflector->getFileName()) . '/' . lcfirst($reflector->getShortName()) . '.latte';
	}

	public function render(): void
	{
		$this->template->render();
	}

}
