<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Candidates;

use Nette\Application\UI\Control;

final class CandidatesOwnHookControl extends Control
{

	public function formatTemplateClass(): ?string
	{
		return CandidatesConventionTemplate::class;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/convention.latte');
	}

}
