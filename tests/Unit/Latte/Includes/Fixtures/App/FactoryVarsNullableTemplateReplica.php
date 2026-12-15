<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Bridges\ApplicationLatte\Template;

final class FactoryVarsNullableTemplateReplica extends Template
{

	/** @var mixed */
	public $baseUrl;

	/** @var string|null */
	public $basePath;

}
