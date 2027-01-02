<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\Reflection\ReflectionProvider;
use function count;
use const DIRECTORY_SEPARATOR;

/**
 * The string a PHP constant holds: as PHPStan types it, a path of `__DIR__` read from the declaration, which PHPStan
 * types as any string.
 */
final class ConstantStrings
{

	private const MAX_DEPTH = 8;

	private ReflectionProvider $reflectionProvider;

	private ScopeFactory $scopeFactory;

	private FileReplacement $replacement;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		ScopeFactory $scopeFactory,
		FileReplacement $replacement
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->scopeFactory = $scopeFactory;
		$this->replacement = $replacement;
	}

	public function ofGlobal(string $constant): ?string
	{
		return $this->typed(new ConstFetch(new Name($constant)));
	}

	public function ofClass(string $class, string $constant): ?string
	{
		return $this->classConstant($class, $constant, 0);
	}

	private function classConstant(string $class, string $constant, int $depth): ?string
	{
		$typed = $this->typed(new ClassConstFetch(new Name($class), $constant));
		if ($typed !== null || $depth > self::MAX_DEPTH || !$this->reflectionProvider->hasClass($class)) {
			return $typed;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if (!$reflection->hasConstant($constant)) {
			return null;
		}

		$declaration = $reflection->getConstant($constant);
		$declaringClass = $declaration->getDeclaringClass();
		$file = $declaringClass->getFileName();

		return $file === null
			? null
			: $this->evaluated($declaration->getValueExpr(), $declaringClass->getName(), $file, $depth + 1);
	}

	private function evaluated(Expr $expr, string $class, string $file, int $depth): ?string
	{
		if ($expr instanceof String_) {
			return $expr->value;
		}

		if ($expr instanceof Dir) {
			return $this->replacement->directoryOf($file);
		}

		if ($expr instanceof Concat) {
			$left = $this->evaluated($expr->left, $class, $file, $depth);
			$right = $this->evaluated($expr->right, $class, $file, $depth);

			return $left === null || $right === null ? null : $left . $right;
		}

		if ($expr instanceof ConstFetch) {
			// PHPStan gives it the separators of all systems, while `__DIR__` is of this one.
			return $expr->name->toString() === 'DIRECTORY_SEPARATOR'
				? DIRECTORY_SEPARATOR
				: $this->ofGlobal($expr->name->toString());
		}

		if (
			!$expr instanceof ClassConstFetch
			|| !$expr->class instanceof Name
			|| !$expr->name instanceof Identifier
			|| ($expr->class->isSpecialClassName() && $expr->class->toLowerString() !== 'self')
		) {
			return null;
		}

		return $this->classConstant(
			$expr->class->isSpecialClassName() ? $class : $expr->class->toString(),
			$expr->name->toString(),
			$depth,
		);
	}

	private function typed(Expr $constant): ?string
	{
		$strings = $this->scopeFactory->create(ScopeContext::create('template.latte'))
			->getType($constant)
			->getConstantStrings();

		return count($strings) === 1 ? $strings[0]->getValue() : null;
	}

}
