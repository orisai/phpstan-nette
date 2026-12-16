<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use RuntimeException;
use function array_pop;
use function explode;
use function extract;
use function file_exists;
use function is_file;
use function sprintf;
use const DIRECTORY_SEPARATOR;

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

	public function renderChecked(): void
	{
		$this->template->render($this->checked('t'));
	}

	public function renderLocated(): void
	{
		$this->template->setFile($this->located('t'));
		$this->template->render();
	}

	public function renderPassedByValue(): void
	{
		$file = __DIR__ . '/t.latte';
		$this->inspect($file);
		$this->template->render($file);
	}

	public function renderPassedByReference(): void
	{
		$file = __DIR__ . '/t.latte';
		$this->rewrite($file);
		$this->template->render($file);
	}

	public function renderPassedToAnUnknownCallee(object $inspector): void
	{
		$file = __DIR__ . '/t.latte';
		$inspector->inspect($file);
		$this->template->render($file);
	}

	private function checked(string $name): string
	{
		$path = sprintf('%s/%s.latte', __DIR__, $name);
		if (!file_exists($path)) {
			throw new RuntimeException($path);
		}

		return $path;
	}

	private function located(string $name): ?string
	{
		$file = __DIR__ . DIRECTORY_SEPARATOR . $name . '.latte';
		if (is_file($file)) {
			return $file;
		} elseif (is_file($name)) {
			return $name;
		}

		return null;
	}

	private function inspect(string $file): void
	{
	}

	private function rewrite(string &$file): void
	{
		$file = __DIR__ . '/other.latte';
	}

}
