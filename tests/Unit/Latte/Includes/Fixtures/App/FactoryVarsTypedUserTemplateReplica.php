<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Bridges\ApplicationLatte\Template;
use Nette\Security\User;

/**
 * $user natively typed without a default, as newer nette/application spells it: uninitialized until written, so absent
 * with the dependency unwired.
 */
final class FactoryVarsTypedUserTemplateReplica extends Template
{

	public ?User $user;

}
