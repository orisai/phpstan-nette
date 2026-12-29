<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use function array_unshift;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function strtolower;

/**
 * A read of a child a template makes on its renderer through literal names, by `$control`, `$presenter`, `{control x}`
 * or `{form x}`.
 */
final class RendererRead
{

	public const CONTROL = 'control';

	public const PRESENTER = 'presenter';

	private const FORM_HELPER = 'form';

	private string $variable;

	/** @var list<string> */
	private array $prefix;

	private Expr $nameExpr;

	private ?Expr $throw;

	/**
	 * @param list<string> $prefix
	 */
	private function __construct(string $variable, array $prefix, Expr $nameExpr, ?Expr $throw)
	{
		$this->variable = $variable;
		$this->prefix = $prefix;
		$this->nameExpr = $nameExpr;
		$this->throw = $throw;
	}

	public static function of(Expr $expr, Scope $scope): ?self
	{
		if ($expr instanceof StaticCall) {
			$name = self::nameOfTag($expr);

			return $name === null ? null : new self(self::CONTROL, [], $name, null);
		}

		$read = self::read($expr);
		if ($read === null) {
			return null;
		}

		[$receiver, $nameExpr, $throw] = $read;
		$prefix = [];
		while (true) {
			if ($receiver instanceof Variable) {
				return is_string($receiver->name) && in_array($receiver->name, [self::CONTROL, self::PRESENTER], true)
					? new self($receiver->name, $prefix, $nameExpr, $throw)
					: null;
			}

			$outer = self::read($receiver);
			if ($outer === null || $outer[2] !== null) {
				return null;
			}

			$names = ComponentPath::offsetNames($scope->getType($outer[1]));
			if (count($names) !== 1) {
				return null;
			}

			array_unshift($prefix, $names[0]);
			$receiver = $outer[0];
		}
	}

	public function getVariable(): string
	{
		return $this->variable;
	}

	/**
	 * @return list<string>
	 */
	public function getPrefix(): array
	{
		return $this->prefix;
	}

	public function getNameExpr(): Expr
	{
		return $this->nameExpr;
	}

	/** The second argument of getComponent(), null for every throwing read. */
	public function getThrow(): ?Expr
	{
		return $this->throw;
	}

	/** Whether the call is the `{form x}` read. */
	public static function isForm(Expr $expr): bool
	{
		return $expr instanceof StaticCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === self::FORM_HELPER;
	}

	/**
	 * The name a compiled `{control x}` or `{form x}` reads of the control provider, which is `$control`.
	 */
	public static function nameOfTag(StaticCall $call): ?Expr
	{
		if (
			!$call->class instanceof Name
			|| ltrim($call->class->toString(), '\\') !== Helpers::class
			|| !$call->name instanceof Identifier
			|| !in_array($call->name->toString(), ['component', self::FORM_HELPER], true)
			|| $call->hasAttribute(Helpers::FORM_SCOPE_ATTRIBUTE)
			|| count($call->args) !== 1
			|| !$call->args[0] instanceof Arg
			|| $call->args[0]->unpack
		) {
			return null;
		}

		return $call->args[0]->value;
	}

	/**
	 * @return array{Expr, Expr, Expr|null}|null
	 */
	private static function read(Expr $expr): ?array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null ? null : [$expr->var, $expr->dim, null];
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
			|| !in_array(strtolower($expr->name->toString()), ['getcomponent', 'offsetget'], true)
		) {
			return null;
		}

		$args = $expr->getArgs();
		if ($args === [] || $args[0]->unpack || $args[0]->name !== null || count($args) > 2) {
			return null;
		}

		return [$expr->var, $args[0]->value, $args[1]->value ?? null];
	}

}
