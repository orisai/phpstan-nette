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
use PHPStan\Type\TypeCombinator;
use function in_array;
use function strlen;
use function substr;

/**
 * Ignores PHPStan's own finding of an existence check MultiplierRowCheckRule answers and its missing offset errors on a
 * multiplier, which creates its children on demand.
 */
final class MultiplierRowCheckIgnoreExtension implements IgnoreErrorExtension
{

	private const MISSING_OFFSET = 'offsetAccess.notFound';

	private const MISSING = ' does not exist.';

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
			&& self::mayBeMultiplier($node, $scope)
		) {
			return true;
		}

		foreach (CheckedOffsets::reportedByPhpstan($error, $node, $scope) as $check) {
			// The rule is created only for an error it may decide.
			if (
				(self::endsWith($error->getMessage(), self::MISSING) && self::mayBeMultiplier($check, $scope))
				|| $this->container->getByType(MultiplierRowCheckRule::class)->decides($check, $scope)
			) {
				return true;
			}
		}

		return false;
	}

	private static function mayBeMultiplier(ArrayDimFetch $read, Scope $scope): bool
	{
		return in_array(
			Multiplier::class,
			TypeCombinator::removeNull($scope->getType($read->var))->getObjectClassNames(),
			true,
		);
	}

	private static function endsWith(string $message, string $end): bool
	{
		return substr($message, -strlen($end)) === $end;
	}

}
