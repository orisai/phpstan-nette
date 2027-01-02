<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Trace\Debug\TraceLabeller;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use function strtolower;

/**
 * What a call does to a component tree in the component model's words, for dumpTrace().
 */
final class ComponentTreeTraceLabeller implements TraceLabeller
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	public function label(CallLike $call, ?ReflectionMethod $target): ?string
	{
		if ($target === null || $call->isPartialFunctionApplication()) {
			return null;
		}

		$declaring = $target->getDeclaringClass()->getName();
		if (
			!$this->reflectionProvider->hasClass($declaring)
			|| !$this->reflectionProvider->getClass($declaring)->is(IContainer::class)
		) {
			return null;
		}

		$args = $call->getArgs();
		switch (strtolower($target->getName())) {
			case 'addcomponent':
				$name = ($args[1] ?? null) instanceof Arg ? $args[1]->value : null;

				return $name instanceof String_ ? "attaches child '" . $name->value . "'" : 'attaches a child';
			case 'removecomponent':
				$child = ($args[0] ?? null) instanceof Arg ? self::childName($args[0]->value) : null;

				return $child === null ? 'removes a child' : "removes child '" . $child . "'";
			case 'getcomponent':
				$name = ($args[0] ?? null) instanceof Arg ? $args[0]->value : null;

				return $name instanceof String_ ? "reads child '" . $name->value . "'" : null;
			default:
				return null;
		}
	}

	private static function childName(Expr $child): ?string
	{
		if ($child instanceof ArrayDimFetch) {
			return ComponentPath::offsetName($child->dim);
		}

		if (
			$child instanceof MethodCall
			&& $child->name instanceof Identifier
			&& strtolower($child->name->toString()) === 'getcomponent'
			&& !$child->isPartialFunctionApplication()
			&& ($child->getArgs()[0] ?? null) instanceof Arg
			&& $child->getArgs()[0]->value instanceof String_
		) {
			return $child->getArgs()[0]->value->value;
		}

		return null;
	}

}
