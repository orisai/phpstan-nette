<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;

/**
 * Ignores PHPStan's missing offset error on a replicator typed by its class, or on a class a replicator may be (one of
 * its ancestors): the rows are created on demand.
 */
final class ReplicatorOffsetIgnoreExtension implements IgnoreErrorExtension
{

	private const IDENTIFIER = 'offsetAccess.notFound';

	private const KDYBY_REPLICATOR = 'Kdyby\Replicator\Container';

	private ControlAnnotationValueTypeReader $catalog;

	public function __construct(ControlAnnotationValueTypeReader $catalog)
	{
		$this->catalog = $catalog;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		if ($error->getIdentifier() !== self::IDENTIFIER || !$node instanceof ArrayDimFetch) {
			return false;
		}

		$reflectionProvider = $this->catalog->getReflectionProvider();
		$replicators = [$reflectionProvider->getClass(Container::class)];
		if ($reflectionProvider->hasClass(self::KDYBY_REPLICATOR)) {
			$replicators[] = $reflectionProvider->getClass(self::KDYBY_REPLICATOR);
		}

		foreach ($scope->getType($node->var)->getObjectClassReflections() as $class) {
			if ($this->catalog->replicatorMetaForContainerType(new ObjectType($class->getName())) !== null) {
				return true;
			}

			foreach ($replicators as $replicator) {
				if ($replicator->is($class->getName())) {
					return true;
				}
			}
		}

		return false;
	}

}
