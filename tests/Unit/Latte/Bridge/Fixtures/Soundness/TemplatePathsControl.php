<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function array_pop;
use function explode;
use function extract;

/**
 * @property-read Template $template
 */
final class TemplatePathsControl extends Control
{

	public function renderAssigned(): void
	{
		$file = __DIR__ . '/t.latte';
		$this->template->render($file);
	}

	public function renderClosureLocal(): void
	{
		$file = __DIR__ . '/t.latte';
		$reset = static function (): string {
			$file = __DIR__ . '/other.latte';

			return $file;
		};
		$this->template->render($file);
	}

	/**
	 * @param list<string> $files
	 */
	public function renderLooped(array $files): void
	{
		$file = __DIR__ . '/t.latte';
		foreach ($files as $file) {
		}

		$this->template->render($file);
	}

	public function renderExtracted(string $other): void
	{
		$file = __DIR__ . '/t.latte';
		extract(['file' => $other]);
		$this->template->render($file);
	}

	public function renderAppended(): void
	{
		$file = __DIR__ . '/t';
		$file .= '.other.latte';
		$this->template->render($file);
	}

	public function renderLastPart(string $other): void
	{
		$parts = explode('/', __DIR__ . '/t.latte');
		$parts[] = $other;
		$this->template->render(__DIR__ . '/' . array_pop($parts));
	}

}
