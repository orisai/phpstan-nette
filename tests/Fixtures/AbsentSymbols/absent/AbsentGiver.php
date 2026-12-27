<?php declare(strict_types = 1);

use Nette\Application\UI\Template;

class AbsentGiver
{

	public static function give(Template $template): void
	{
		$template->value = 'made';
	}

}
