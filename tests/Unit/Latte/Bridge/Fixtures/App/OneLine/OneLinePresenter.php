<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLine;

use Nette\Application\UI\Presenter;

class OneLineDecoyPresenter extends Presenter { protected function createComponentGrid(): OneLineGrid { return new OneLineGrid(); } } final class OneLinePresenter extends Presenter { protected function createComponentGrid(): OneLineGrid { $grid = new OneLineGrid(); $grid->onReload[] = static function (OneLineGrid $reloaded): void { $reloaded->template->wired = true; }; return $grid; } }
