<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\LinkGenerator;

final class ActionReadLinks
{

	public function links(LinkGenerator $generator): void
	{
		$generator->link('Own:ParameterAction:export');
		$generator->link('Own:ParametersAction:export');
		$generator->link('Own:RequestAction:export');
		$generator->link('Own:ActionKey:export');
		$generator->link('Own:ViewRead:export');
		$generator->link('Own:OtherParameter:export');
		$generator->link('Own:LocalParametersAction:export');
		$generator->link('Own:PassedParametersAction:export');
		$generator->link('Own:PassedOtherParameters:export');
		$generator->link('Own:DecidedAction:export');
		$generator->link('Own:DecidedAction:import');
		$generator->link('Own:AssignedAction:export');
		$generator->link('Own:ClosureAction:export');
		$generator->link('Own:DynamicAction:export');
		$generator->link('Own:ReplacedAction:export');
	}

}
