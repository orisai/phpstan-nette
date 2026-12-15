<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class OneLineParametersControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/empty.latte', $this->parameters());
	}

	/** @return array<string, int> */
	private function parameters(): array { return ['own' => 1]; } } final class OneLineParametersDecoy { /** @return array<string, int> */ private function parameters(): array { return ['decoy' => 2]; } }
