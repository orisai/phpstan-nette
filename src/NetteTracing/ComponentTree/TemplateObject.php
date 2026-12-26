<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use function array_keys;
use function strtolower;

/**
 * The template of the traced control, one object keeping what the code writes to it. Its own methods change nothing a
 * variable holds.
 */
final class TemplateObject
{

	public const ID = 'template';

	private const FIELD = 'template';

	private const KEEPING = [
		'render' => true,
		'rendertostring' => true,
		'__tostring' => true,
		'getlatte' => true,
		'setfile' => true,
		'getfile' => true,
		'settranslator' => true,
	];

	/** The methods of the default template writing variables. */
	private const WRITING = [
		'add' => true,
		'setparameters' => true,
	];

	/**
	 * Whether the expression is named as a read of a control's template.
	 */
	public static function isNamed(Expr $expr): bool
	{
		return ($expr instanceof PropertyFetch || $expr instanceof MethodCall)
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === ($expr instanceof PropertyFetch ? self::FIELD : 'gettemplate');
	}

	/**
	 * @param callable(Expr): (ClassReflection|null) $classOf
	 * @return array<string, true>
	 */
	public static function read(Expr $expr, Frame $frame, PathState $state, TraceHooks $hooks, callable $classOf): array
	{
		if (
			!($expr instanceof PropertyFetch || $expr instanceof MethodCall)
			|| !self::isNamed($expr)
			|| array_keys(Values::of($expr->var, $frame, $state, $hooks)) !== [ValueId::ENTRY]
		) {
			return [];
		}

		$class = $classOf($expr->var);

		return $class !== null
			&& $class->is(Control::class)
			&& !$class->hasNativeProperty(self::FIELD)
			&& $class->getNativeMethod('getTemplate')->getDeclaringClass()->getName() === Control::class
			? [self::ID => true]
			: [];
	}

	/**
	 * The traced control holds its template: code it is handed to reaches what the template holds.
	 */
	public static function held(PathState $state): PathState
	{
		return $state->fields(self::ID) === [] || $state->field(ValueId::ENTRY, self::FIELD) !== []
			? $state
			: $state->withField(ValueId::ENTRY, self::FIELD, [self::ID => true]);
	}

	public static function models(ReflectionMethod $target): bool
	{
		$method = strtolower($target->getName());
		$keeping = isset(self::KEEPING[$method]);
		if (!$keeping && !isset(self::WRITING[$method])) {
			return false;
		}

		$class = $target->getDeclaringClass()->getName();

		return $keeping
			? $class === Template::class || $class === UiTemplate::class
			: $class === DefaultTemplate::class;
	}

	/**
	 * Whether the call writes variables of the traced control's template.
	 */
	public static function writes(CallLike $call, Frame $frame, PathState $state, TraceHooks $hooks): bool
	{
		return $call instanceof MethodCall
			&& $call->name instanceof Identifier
			&& isset(self::WRITING[$call->name->toLowerString()])
			&& Values::of($call->var, $frame, $state, $hooks) === [self::ID => true];
	}

	/**
	 * A modelled call, and a writing one where the template's declared class does not have it.
	 *
	 * @param string $method the called method's name
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState}
	 */
	public static function call(
		string $method,
		CallLike $call,
		Frame $frame,
		PathState $state,
		TraceHooks $hooks
	): array
	{
		$method = strtolower($method);
		if (!isset(self::WRITING[$method])) {
			return [Flow::NEXT, $state];
		}

		$args = $call->isPartialFunctionApplication() ? [] : $call->getArgs();
		$templates = $call instanceof StaticCall ? [] : Values::of($call->var, $frame, $state, $hooks);
		$written = self::written($method, $args);
		foreach ($written ?? [] as $name => $value) {
			$held = Values::of($value, $frame, $state, $hooks);
			unset($held[ValueId::ENTRY]);
			if ($held === []) {
				continue;
			}

			if ($templates !== [self::ID => true]) {
				$written = null;

				break;
			}

			$state = $state->withField(self::ID, (string) $name, $held);
		}

		if ($written === null) {
			$ids = [];
			foreach ($args as $arg) {
				$ids += self::within($arg->value, $frame, $state, $hooks);
			}

			unset($ids[ValueId::ENTRY]);
			$state = $ids === [] ? $state : $hooks->escaped($ids, $frame, $state);
		}

		return [
			Flow::NEXT,
			self::held($state)->withLocal($frame->activation(), ValueId::result($call), $templates),
		];
	}

	/**
	 * @param array<Arg> $args
	 * @return array<array-key, Expr>|null null for names the call does not write as literals
	 */
	private static function written(string $method, array $args): ?array
	{
		foreach ($args as $arg) {
			if ($arg->unpack || $arg->name !== null) {
				return null;
			}
		}

		if ($method === 'add') {
			return isset($args[1]) && $args[0]->value instanceof String_
				? [$args[0]->value->value => $args[1]->value]
				: null;
		}

		if (!isset($args[0]) || !$args[0]->value instanceof Array_) {
			return null;
		}

		$written = [];
		foreach ($args[0]->value->items as $item) {
			if ($item->unpack || !$item->key instanceof String_) {
				return null;
			}

			$written[$item->key->value] = $item->value;
		}

		return $written;
	}

	/**
	 * @return array<string, true>
	 */
	private static function within(Expr $value, Frame $frame, PathState $state, TraceHooks $hooks): array
	{
		if (!$value instanceof Array_) {
			return Values::of($value, $frame, $state, $hooks);
		}

		$ids = [];
		foreach ($value->items as $item) {
			$ids += self::within($item->value, $frame, $state, $hooks);
		}

		return $ids;
	}

}
