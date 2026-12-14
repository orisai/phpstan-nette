<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Http\IRequest;
use Nette\Security\User;
use ReflectionClass;

final class TemplateFactories
{

	/** A TemplateFactory on any nette/application line: 3.3 has no cacheStorage parameter before templateClass. */
	public static function create(
		LatteFactory $latteFactory,
		?IRequest $httpRequest = null,
		?User $user = null,
		?string $templateClass = null
	): TemplateFactory
	{
		$args = InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
			? [$latteFactory, $httpRequest, $user, $templateClass]
			: [$latteFactory, $httpRequest, $user, null, $templateClass];

		return (new ReflectionClass(TemplateFactory::class))->newInstanceArgs($args);
	}

}
