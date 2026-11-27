<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Bridges\ApplicationLatte\Template;

final class CooperationTemplate extends Template
{

	public CooperationControl $control;

	public bool $readOnly;

}
