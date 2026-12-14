<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use function in_array;

/**
 * Ignores PHPStan's own finding of a missing offset or property where FormValueReadRule reports the read with its cause.
 */
final class FormValueReadIgnoreExtension implements IgnoreErrorExtension
{

	private const IDENTIFIERS = ['offsetAccess.notFound', 'property.notFound'];

	private FormValueReadRule $rule;

	public function __construct(FormValueReadRule $rule)
	{
		$this->rule = $rule;
	}

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		return in_array($error->getIdentifier(), self::IDENTIFIERS, true)
			&& ($node instanceof ArrayDimFetch || $node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch)
			&& $this->rule->errorsAt($node, $scope) !== [];
	}

}
