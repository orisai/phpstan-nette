<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use Nette\Application\UI\Multiplier;
use OriPhpstan\Nette\Component\Shape\CheckedOffsets;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\Container;
use function in_array;

/**
 * Ignores PHPStan's own finding of an existence check MultiplierRowCheckRule answers and its missing offset error on a
 * multiplier, which creates its children on demand.
 */
final class MultiplierRowCheckIgnoreExtension implements IgnoreErrorExtension
{

	private const MISSING_OFFSET = 'offsetAccess.notFound';

	private Container $container;

	public function __construct(Container $container)
	{
		$this->container = $container;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		if (
			$error->getIdentifier() === self::MISSING_OFFSET
			&& $node instanceof ArrayDimFetch
			&& in_array(Multiplier::class, $scope->getType($node->var)->getObjectClassNames(), true)
		) {
			return true;
		}

		foreach (CheckedOffsets::reportedByPhpstan($error, $node, $scope) as $check) {
			// The rule is created only for an error it may decide.
			if ($this->container->getByType(MultiplierRowCheckRule::class)->decides($check, $scope)) {
				return true;
			}
		}

		return false;
	}

}
