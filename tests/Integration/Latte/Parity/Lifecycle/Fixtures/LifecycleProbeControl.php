<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures;

use Nette\Application\UI\Control;

/**
 * @orisai-nette-component-scope anyone any
 */
final class LifecycleProbeControl extends Control
{

	/** @var list<string> */
	public array $log = [];

	/** @var array<string, callable(self): void> */
	public array $hooks = [];

	public ?string $renderedFile = null;

	protected function createComponentInner(): self
	{
		return new self();
	}

	public function handleProbe(): void
	{
		$this->log[] = 'handleProbe';
		$this->callHook('signal');
	}

	public function render(): void
	{
		$this->log[] = 'render';
		$this->callHook('render');
		$file = $this->getTemplate()->getFile();
		$this->renderedFile = $file === null ? null : (string) $file;
	}

	private function callHook(string $phase): void
	{
		if (isset($this->hooks[$phase])) {
			($this->hooks[$phase])($this);
		}
	}

}
