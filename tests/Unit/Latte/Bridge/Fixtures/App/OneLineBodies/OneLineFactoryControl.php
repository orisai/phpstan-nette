<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class OneLineFactoryControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/empty.latte');
	}

	public static function create(): self { $control = new self(); $control->template->made = 1; return $control; } } final class OneLineFactoryDecoy { public static function create(): int { return 1; } }
