<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class OneLineFilterControl extends Control
{

	public function render(): void
	{
		$this->template->addFilter('own', [$this, 'own']);
		$this->template->render(__DIR__ . '/empty.latte');
	}

	private function own(int $i): string { return (string) $i; } } final class OneLineFilterDecoy { private function own(bool $b): int { return 1; } }
