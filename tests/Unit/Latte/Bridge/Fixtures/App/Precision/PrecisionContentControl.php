<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use ReflectionClass;
use function dirname;
use function get_class;
use function in_array;
use function is_file;
use function spl_object_id;

abstract class PrecisionContentControl extends Control
{

	private TemplateFactory $templateFactory;

	public function __construct(TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = $this->templateFactory->createTemplate($this);
		$template->setFile($this->createFileName());

		return $template;
	}

	private function createFileName(): string
	{
		$fileName = (string) (new ReflectionClass($this))->getFileName();
		get_class($this);
		spl_object_id($this);
		in_array($this, [], true);

		return is_file($fileName) ? dirname($fileName) . '/precision.latte' : '';
	}

	public function render(): void
	{
		$this->getTemplate()->render();
	}

	abstract protected function source(): string;

	public function renderSourced(): void
	{
		$this->template->sourced = $this->source();
		$this->template->render(__DIR__ . '/precision.latte');
	}

}
