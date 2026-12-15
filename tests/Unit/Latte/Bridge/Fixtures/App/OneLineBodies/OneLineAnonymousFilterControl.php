<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class OneLineAnonymousFilterControl extends Control
{

	public function render(): void
	{
		$this->template->addFilter('own', [$this, 'own']);
		$this->template->render(__DIR__ . '/empty.latte');
	}

	private function own(int $i): string { return (string) $i; } public function decoy(): object { return new class { private function own(bool $b): int { return 1; } }; }

}
