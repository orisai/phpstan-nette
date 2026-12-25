<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Shape\CheckedOffsets;
use PhpParser\Node;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\Container;

/**
 * Ignores PHPStan's own finding of an existence check MultiplierRowCheckRule answers.
 */
final class MultiplierRowCheckIgnoreExtension implements IgnoreErrorExtension
{

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		foreach (CheckedOffsets::reportedByPhpstan($error, $node, $scope) as $check) {
			// The rule is created only for an error it may decide.
			if ($this->container->getByType(MultiplierRowCheckRule::class)->decides($check, $scope)) {
				return true;
			}
		}

		return false;
	}

}
