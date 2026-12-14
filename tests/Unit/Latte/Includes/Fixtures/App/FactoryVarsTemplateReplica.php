<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Bridges\ApplicationLatte\Template;
use stdClass;

/**
 * The vendor DefaultTemplate surface: untyped properties, $flashes the only one with a default.
 */
class FactoryVarsTemplateReplica extends Template
{

	/** @var FactoryVarsPresenterReplica */
	public $presenter;

	/** @var FactoryVarsControlReplica */
	public $control;

	/** @var FactoryVarsUserReplica */
	public $user;

	/** @var string */
	public $baseUrl;

	/** @var string */
	public $basePath;

	/** @var array<stdClass> */
	public $flashes = [];

}
