<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function preg_match;

/**
 * @property-read Template $template
 */
final class TypingControl extends Control
{

	public function render(): void
	{
		$this->template->enum = Suit::Hearts;
		$this->template->constant = Suit::Label;
		$matches = null;
		preg_match('~x~', 'x', $matches);
		$this->template->matches = $matches;
		$out = null;
		$this->fill($out);
		$this->template->out = $out;
		$read = 1;
		$this->read($read);
		$this->template->read = $read;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderUnresolved(object $object): void
	{
		$value = 1;
		$object->change($value);
		$this->template->value = $value;
		$this->template->render(__DIR__ . '/t.latte');
	}

	/**
	 * @param-out int $out
	 */
	private function fill(?int &$out): void
	{
		$out = 1;
	}

	private function read(int $value): void
	{
	}

}
