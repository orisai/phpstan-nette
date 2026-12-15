<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use OriPhpstan\Trace\Debug\TraceLabeller;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use ReflectionNamedType;
use function sprintf;
use function strncmp;
use function strrpos;
use function strtolower;
use function substr;

/**
 * What a call does to a form in the forms domain's words, for dumpTrace().
 */
final class FormsTraceLabeller implements TraceLabeller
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
		if (!$this->reflectionProvider->hasClass($declaring)) {
			return null; // @codeCoverageIgnore reflection knows the declaring class of a method of a reflected class
		}

		$class = $this->reflectionProvider->getClass($declaring);
		$name = strtolower($target->getName());
		$args = $call->getArgs();
		$first = ($args[0] ?? null) instanceof Arg ? $args[0]->value : null;
		if ($class->is(Container::class)) {
			if ($name === 'setdefaults' || $name === 'setvalues') {
				return $name === 'setdefaults' ? 'writes default values' : 'writes values';
			}

			if (strncmp($name, 'add', 3) !== 0 || $name === 'addcomponent' || !$first instanceof String_) {
				return null;
			}

			$returned = $target->getReturnType();
			$control = $returned instanceof ReflectionNamedType && !$returned->isBuiltin()
				? self::short($returned->getName())
				: null;

			return sprintf(
				"adds %s '%s'%s",
				$name === 'addcontainer' ? 'container' : 'child',
				$first->value,
				$control === null || $name === 'addcontainer' ? '' : ' (' . $control . ')',
			);
		}

		if (!$class->is(BaseControl::class)) {
			return null;
		}

		switch ($name) {
			case 'setrequired':
				return $first instanceof ConstFetch && $first->name->toLowerString() === 'false'
					? 'sets not required'
					: 'sets required';
			case 'setdisabled':
				return 'disables';
			case 'setomitted':
				return 'omits from the values';
			case 'setvalue':
			case 'setdefaultvalue':
				return 'writes value ' . ($first === null ? 'null' : self::literal($first));
			case 'setfixedvalue':
				return 'fixes value ' . ($first === null ? 'null' : self::literal($first));
			default:
				return null;
		}
	}

	private static function literal(Expr $value): string
	{
		if ($value instanceof String_) {
			return 'string';
		}

		if ($value instanceof Int_) {
			return 'int';
		}

		if ($value instanceof Float_) {
			return 'float';
		}

		if ($value instanceof Array_) {
			return 'array';
		}

		if ($value instanceof ConstFetch) {
			$name = $value->name->toLowerString();

			return $name === 'null' ? 'null' : ($name === 'true' || $name === 'false' ? 'bool' : 'of a constant');
		}

		return 'of an expression';
	}

	private static function short(string $class): string
	{
		$separator = strrpos($class, '\\');

		return $separator === false ? $class : substr($class, $separator + 1);
	}

}
