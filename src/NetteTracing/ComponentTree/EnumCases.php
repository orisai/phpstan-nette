<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\EnumCaseReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use function array_values;
use function count;
use function in_array;
use function is_int;
use function is_string;
use function strtolower;

/**
 * @internal
 */
final class EnumCases
{

	private ReflectionProvider $reflectionProvider;

	private ?MethodSummaries $summaries;

	/** @var list<string> */
	private array $readFiles = [];

	public function __construct(ReflectionProvider $reflectionProvider, ?MethodSummaries $summaries)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
	}

	// The files of the enums read.

	/**
	 * @return list<string>
	 */
	public function getReadFiles(): array
	{
		return $this->readFiles;
	}

	// The cases of an enum, in order, as an enum's cases() lists them; null for a class that is no enum.

	/**
	 * @return list<EnumCaseReflection>|null
	 */
	public function cases(Name $class, Frame $frame): ?array
	{
		$enum = $this->enum($class, $frame->getLexicalClass());

		return $enum === null ? null : array_values($this->read($enum)->getEnumCases());
	}

	// The case a class constant fetch names; null for anything else.
	public function caseOf(Expr $expr, Frame $frame): ?EnumCaseReflection
	{
		return $this->caseIn($expr, $frame->getLexicalClass());
	}

	private function caseIn(Expr $expr, ClassReflection $lexical): ?EnumCaseReflection
	{
		if (!$expr instanceof ClassConstFetch || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
			return null;
		}

		$enum = $this->enum($expr->class, $lexical);
		$name = $expr->name->toString();

		return $enum !== null && $enum->hasEnumCase($name) ? $this->read($enum)->getEnumCase($name) : null;
	}

	public static function expressionOf(EnumCaseReflection $case): ClassConstFetch
	{
		return new ClassConstFetch(new FullyQualified($case->getDeclaringEnum()->getName()), $case->getName());
	}

	// A case's name or backing value, as a literal; null for any other property or a case of no backing value.
	public function property(EnumCaseReflection $case, string $property): ?Expr
	{
		if ($property === 'name') {
			return new String_($case->getName());
		}

		$value = $property === 'value' ? $case->getBackingValueType() : null;

		return $value === null ? null : self::literal($value);
	}

	// What a method of no parameters returns for the case, as a literal: read off its body where it is a single return of
	// a match or a constant array indexed by the case's name or value, or a switch of returns, over $this; else the one
	// constant PHPStan types its return as. Null where neither tells.
	public function method(EnumCaseReflection $case, string $method): ?Expr
	{
		$enum = $case->getDeclaringEnum();
		if (!$enum->hasMethod($method)) {
			return null;
		}

		$returned = $this->returned($enum, $case, $method);
		if ($returned !== null) {
			return $returned;
		}

		$variants = $enum->getMethod($method, new OutOfClassScope())->getVariants();

		return count($variants) === 1 && $variants[0]->getParameters() === []
			? self::literal($variants[0]->getReturnType())
			: null;
	}

	private function returned(ClassReflection $enum, EnumCaseReflection $case, string $method): ?Expr
	{
		$native = $enum->getNativeReflection()->getMethod($method);
		$file = $native->getFileName();
		$line = $native->getStartLine();
		$node = $this->summaries === null || $file === false || $line === false
			? null
			: $this->summaries->methodNode($file, $line, $method);
		if ($node === null || $node->params !== [] || $node->stmts === null || count($node->stmts) !== 1) {
			return null;
		}

		$this->readFiles[] = $file;
		$stmt = $node->stmts[0];
		if ($stmt instanceof Switch_ && self::isThis($stmt->cond)) {
			$matched = false;
			foreach ([false, true] as $default) {
				foreach ($stmt->cases as $branch) {
					if ($branch->cond === null) {
						$matched = $matched || $default;
					} elseif (!$default && !$matched) {
						$other = $this->caseIn($branch->cond, $enum);
						if ($other === null || $other->getDeclaringEnum()->getName() !== $enum->getName()) {
							return null;
						}

						$matched = $other->getName() === $case->getName();
					}

					if ($matched && $branch->stmts !== []) {
						return count($branch->stmts) === 1
							&& $branch->stmts[0] instanceof Return_
							&& $branch->stmts[0]->expr !== null
								? $this->constant($branch->stmts[0]->expr, $enum)
								: null;
					}
				}
			}

			return null;
		}

		if (!$stmt instanceof Return_ || $stmt->expr === null) {
			return null;
		}

		$expr = $stmt->expr;
		if ($expr instanceof Match_ && self::isThis($expr->cond)) {
			$fallback = null;
			foreach ($expr->arms as $arm) {
				if ($arm->conds === null) {
					$fallback = $arm->body;

					continue;
				}

				foreach ($arm->conds as $cond) {
					$other = $this->caseIn($cond, $enum);
					if ($other === null || $other->getDeclaringEnum()->getName() !== $enum->getName()) {
						return null;
					}

					if ($other->getName() === $case->getName()) {
						return $this->constant($arm->body, $enum);
					}
				}
			}

			return $fallback === null ? null : $this->constant($fallback, $enum);
		}

		if (
			$expr instanceof ArrayDimFetch
			&& $expr->var instanceof ClassConstFetch
			&& $expr->dim instanceof PropertyFetch
			&& self::isThis($expr->dim->var)
			&& $expr->dim->name instanceof Identifier
		) {
			$map = $this->constantType($expr->var, $enum);
			$key = $this->property($case, $expr->dim->name->toString());
			if ($map === null || !$key instanceof String_ && !$key instanceof Int_) {
				return null;
			}

			$offset = $key instanceof String_
				? new ConstantStringType($key->value)
				: new ConstantIntegerType($key->value);

			return $map->isConstantArray()->yes() && $map->hasOffsetValueType($offset)->yes()
				? self::literal($map->getOffsetValueType($offset))
				: null;
		}

		return $this->constant($expr, $enum);
	}

	private function constant(Expr $expr, ClassReflection $enum): ?Expr
	{
		if ($expr instanceof String_ || $expr instanceof Int_) {
			return $expr;
		}

		$type = $expr instanceof ClassConstFetch ? $this->constantType($expr, $enum) : null;

		return $type === null ? null : self::literal($type);
	}

	private function constantType(ClassConstFetch $expr, ClassReflection $enum): ?Type
	{
		if (
			!$expr->class instanceof Name
			|| !in_array(strtolower($expr->class->toString()), ['self', 'static'], true)
			&& $expr->class->toString() !== $enum->getName()
			|| !$expr->name instanceof Identifier
			|| $enum->hasEnumCase($expr->name->toString())
			|| !$enum->hasConstant($expr->name->toString())
		) {
			return null;
		}

		return $enum->getConstant($expr->name->toString())->getValueType();
	}

	private static function literal(Type $type): ?Expr
	{
		$values = $type->getConstantScalarValues();
		if (count($values) !== 1 || !$type->isConstantScalarValue()->yes()) {
			return null;
		}

		return is_string($values[0]) ? new String_($values[0]) : (is_int($values[0]) ? new Int_($values[0]) : null);
	}

	private static function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	private function enum(Name $class, ClassReflection $lexical): ?ClassReflection
	{
		$lower = strtolower($class->toString());
		$reflection = in_array($lower, ['self', 'static'], true)
			? $lexical
			: ($this->reflectionProvider->hasClass($class->toString())
				? $this->reflectionProvider->getClass($class->toString())
				: null);

		return $reflection !== null && $reflection->isEnum() ? $reflection : null;
	}

	private function read(ClassReflection $enum): ClassReflection
	{
		$file = $enum->getFileName();
		if ($file !== null) {
			$this->readFiles[] = $file;
		}

		return $enum;
	}

}
