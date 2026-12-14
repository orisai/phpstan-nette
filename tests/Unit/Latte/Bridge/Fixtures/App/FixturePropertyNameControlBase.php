<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use ReflectionClass;
use function assert;
use function basename;
use function dirname;
use function is_file;
use function lcfirst;
use const DIRECTORY_SEPARATOR;

/**
 * A control base naming its template by a class property; only a null property derives the name, from the directory
 * basename, resolved on the entry class.
 */
class FixturePropertyNameControlBase extends Control
{

	/** @var string|null */
	protected $layout = 'default';

	public function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		assert($template instanceof Template);
		$template->setFile($this->createFileName());

		return $template;
	}

	private function createFileName(): string
	{
		if ($this->layout && is_file($this->layout)) {
			return $this->layout;
		}

		$fileName = (new ReflectionClass($this))->getFileName();
		$path = dirname($fileName);
		$name = $this->layout ?? lcfirst(basename($path, '.php'));

		return $path . DIRECTORY_SEPARATOR . $name . '.latte';
	}

}
