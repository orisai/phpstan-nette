<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Nette\Utils\Strings;
use OriPhpstan\Nette\Support\NamedPath;
use OriPhpstan\Nette\Support\PassedArguments;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Encapsed;
use PhpParser\Node\Scalar\EncapsedStringPart;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function array_merge;
use function count;
use function in_array;
use function is_string;
use function lcfirst;
use function preg_match;
use function preg_replace;
use function preg_split;
use function spl_object_id;
use function str_replace;
use function strlen;
use function strpos;
use function strrpos;
use function strtolower;
use function strtr;
use function substr;
use function ucfirst;
use function usort;
use const DIRECTORY_SEPARATOR;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * The files a template file argument may name, read from the AST alone: a literal path, a pattern (`*` for each unknown
 * part of a file name in a literal directory), the alternatives of a choice, a late-bound method's returns, or unknown.
 *
 * @phpstan-type Alternative array{kind: self::LITERAL|self::PATTERN|self::UNKNOWN, path: string}
 */
final class TemplatePathResolver
{

	public const LITERAL = 'literal';

	public const PATTERN = 'pattern';

	public const UNKNOWN = 'unknown';

	private const WILDCARD = "\0*";

	private const MAX_DEPTH = 8;

	private ReflectionProvider $reflectionProvider;

	private PassedArguments $arguments;

	private MethodSummaries $summaries;

	private CallResolver $calls;

	/** @var list<string> */
	private array $readSet = [];

	private FileReplacement $replacement;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		CallResolver $calls,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->calls = $calls;
		$this->arguments = new PassedArguments($reflectionProvider);
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Alternative>
	 */
	public function alternatives(Expr $expr, Frame $frame, array &$readSet): array
	{
		$parts = $this->parts(
			$expr,
			$frame->getEntryClass(),
			$frame->getLexicalClass(),
			$frame->getFile(),
			$frame->getNode(),
			0,
			[],
		);
		$alternatives = [];
		foreach ($parts as $part) {
			$alternative = self::alternativeOf($part);
			$alternatives[$alternative['kind'] . "\0" . $alternative['path']] = $alternative;
		}

		usort(
			$alternatives,
			static fn (array $a, array $b): int => [$a['kind'], $a['path']] <=> [$b['kind'], $b['path']],
		);
		foreach ($this->readSet as $file) {
			$readSet[] = $file;
		}

		$this->readSet = [];

		return $alternatives;
	}

	/**
	 * A path built from literal and unknown parts: a pattern when its directory is literal and only the file name has
	 * unknown parts, else unknown.
	 *
	 * @return Alternative
	 */
	private static function alternativeOf(?string $part): array
	{
		if ($part === null) {
			return ['kind' => self::UNKNOWN, 'path' => ''];
		}

		if (strpos($part, self::WILDCARD) === false) {
			return ['kind' => self::LITERAL, 'path' => NamedPath::real($part) ?? $part];
		}

		$part = strtr($part, DIRECTORY_SEPARATOR, '/');
		$slash = strrpos($part, '/');
		$directory = $slash === false ? '' : substr($part, 0, $slash);
		if ($directory === '' || strpos($directory, self::WILDCARD) !== false) {
			return ['kind' => self::UNKNOWN, 'path' => ''];
		}

		$realDirectory = NamedPath::real($directory);
		$name = str_replace(self::WILDCARD, '*', substr($part, $slash + 1));
		$name = (string) preg_replace('~\*+~', '*', $name);
		if (
			$realDirectory === null
			|| !NamedPath::isPossible($name)
			|| substr($name, -6) !== '.latte'
			|| $name === '*.latte'
		) {
			return ['kind' => self::UNKNOWN, 'path' => ''];
		}

		return ['kind' => self::PATTERN, 'path' => $realDirectory . '/' . $name];
	}

	/**
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @param array<string, true> $stack
	 * @return list<string|null> null for a part nothing names
	 */
	private function parts(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $file,
		$node,
		int $depth,
		array $stack
	): array
	{
		if ($depth > self::MAX_DEPTH) {
			return [null];
		}

		if ($expr instanceof String_) {
			return [$expr->value];
		}

		if ($expr instanceof Dir) {
			return [$this->replacement->directoryOf($file)];
		}

		if ($expr instanceof Expr\CallLike && $expr->isPartialFunctionApplication()) {
			return [null];
		}

		if ($expr instanceof Concat) {
			return self::product(
				$this->partsOrWildcard($expr->left, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
				$this->partsOrWildcard($expr->right, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
			);
		}

		if ($expr instanceof Encapsed) {
			$result = [''];
			foreach ($expr->parts as $part) {
				$result = self::product(
					$result,
					$part instanceof EncapsedStringPart
						? [$part->value]
						: $this->partsOrWildcard($part, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
				);
			}

			return $result;
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& strtolower(
				$expr->name->toString(),
			) === 'sprintf'
		) {
			return $this->sprintfParts($expr, $entryClass, $lexicalClass, $file, $node, $depth, $stack);
		}

		if ($expr instanceof Coalesce) {
			return array_merge(
				$this->parts($expr->left, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
				$this->parts($expr->right, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
			);
		}

		if ($expr instanceof Ternary) {
			return array_merge(
				$this->parts($expr->if ?? $expr->cond, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
				$this->parts($expr->else, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack),
			);
		}

		if ($expr instanceof Variable && is_string($expr->name)) {
			$values = $this->assignedValues($node, $expr, $lexicalClass);
			if ($values === null) {
				return [null];
			}

			$parts = [];
			foreach ($values as $value) {
				foreach ($this->parts($value, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack) as $part) {
					$parts[] = $part;
				}
			}

			return $parts;
		}

		if ($expr instanceof ClassConstFetch && $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'class') {
			return [self::className($expr->class, $entryClass, $lexicalClass)];
		}

		if ($expr instanceof FuncCall && $expr->name instanceof Name) {
			return $this->functionParts(
				strtolower($expr->name->toString()),
				$expr,
				$entryClass,
				$lexicalClass,
				$file,
				$node,
				$depth,
				$stack,
			);
		}

		if (
			$expr instanceof StaticCall
			&& $expr->class instanceof Name
			&& $expr->class->toString() === Strings::class
			&& $expr->name instanceof Identifier
			&& in_array(strtolower($expr->name->toString()), ['firstlower', 'firstupper'], true)
		) {
			return $this->casedParts(
				strtolower($expr->name->toString()) === 'firstlower' ? 'lcfirst' : 'ucfirst',
				$expr->getArgs()[0]->value ?? null,
				$entryClass,
				$lexicalClass,
				$file,
				$node,
				$depth,
				$stack,
			);
		}

		if ($expr instanceof MethodCall || $expr instanceof StaticCall) {
			return $this->returnedParts($expr, $entryClass, $lexicalClass, $depth, $stack);
		}

		return [null];
	}

	/**
	 * The name of a class an expression names: `static::class`, `$this::class` and `get_class($this)` the traced class,
	 * `self::class` the class whose source holds it.
	 *
	 * @param Name|Expr $class
	 */
	private static function className($class, ClassReflection $entryClass, ClassReflection $lexicalClass): ?string
	{
		if ($class instanceof Variable) {
			return $class->name === 'this' ? $entryClass->getName() : null;
		}

		if (!$class instanceof Name) {
			return null;
		}

		$name = strtolower($class->toString());
		if ($name === 'static') {
			return $entryClass->getName();
		}

		if ($name === 'self') {
			return $lexicalClass->getName();
		}

		if ($name === 'parent') {
			$parent = $lexicalClass->getParentClass();

			return $parent === null ? null : $parent->getName();
		}

		return $class->toString();
	}

	/**
	 * The parts of a template name built from a class name: `lcfirst()`, `ucfirst()`, the class itself, and the last
	 * segment of an `explode()` (`array_pop()`, `end()` of a local assigned one).
	 *
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @param array<string, true> $stack
	 * @return list<string|null>
	 */
	private function functionParts(
		string $function,
		FuncCall $call,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $file,
		$node,
		int $depth,
		array $stack
	): array
	{
		$argument = $call->isPartialFunctionApplication() ? null : ($call->getArgs()[0]->value ?? null);
		if ($function === 'lcfirst' || $function === 'ucfirst') {
			return $this->casedParts($function, $argument, $entryClass, $lexicalClass, $file, $node, $depth, $stack);
		}

		if ($function === 'get_called_class' && $argument === null) {
			return [$entryClass->getName()];
		}

		if ($function === 'get_class') {
			return [$argument === null ? null : self::className($argument, $entryClass, $lexicalClass)];
		}

		if (
			(
				$function !== 'array_pop'
				&& $function !== 'end'
			)
			|| !$argument instanceof Variable
			|| !is_string($argument->name)
		) {
			return [null];
		}

		$parts = [];
		foreach ($this->assignedValues($node, $argument, $lexicalClass) ?? [] as $value) {
			$separator = $value instanceof FuncCall && $value->name instanceof Name
				&& strtolower($value->name->toString()) === 'explode'
				? $value->getArgs()[0]->value ?? null
				: null;
			$subject = $value instanceof FuncCall ? $value->getArgs()[1]->value ?? null : null;
			if (!$separator instanceof String_ || $separator->value === '' || $subject === null) {
				return [null];
			}

			foreach ($this->parts($subject, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack) as $part) {
				$cut = $part === null ? false : strrpos($part, $separator->value);
				$last = $part === null
					? null
					: ($cut === false ? $part : substr(
						$part,
						$cut + strlen($separator->value),
					));
				$parts[] = $last === null || strpos($last, self::WILDCARD) !== false ? null : $last;
			}
		}

		return $parts === [] ? [null] : $parts;
	}

	/**
	 * @param 'lcfirst'|'ucfirst' $function
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @param array<string, true> $stack
	 * @return list<string|null>
	 */
	private function casedParts(
		string $function,
		?Expr $argument,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $file,
		$node,
		int $depth,
		array $stack
	): array
	{
		if ($argument === null) {
			return [null];
		}

		$parts = [];
		foreach ($this->parts($argument, $entryClass, $lexicalClass, $file, $node, $depth + 1, $stack) as $part) {
			$parts[] = $part === null ? null : ($function === 'lcfirst' ? lcfirst($part) : ucfirst($part));
		}

		return $parts;
	}

	/**
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @param array<string, true> $stack
	 * @return list<string|null>
	 */
	private function partsOrWildcard(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $file,
		$node,
		int $depth,
		array $stack
	): array
	{
		$parts = [];
		foreach ($this->parts($expr, $entryClass, $lexicalClass, $file, $node, $depth, $stack) as $part) {
			$parts[] = $part ?? self::WILDCARD;
		}

		return $parts;
	}

	/**
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @param array<string, true> $stack
	 * @return list<string|null>
	 */
	private function sprintfParts(
		FuncCall $call,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $file,
		$node,
		int $depth,
		array $stack
	): array
	{
		$format = $call->args[0] ?? null;
		if (!$format instanceof Arg || !$format->value instanceof String_) {
			return [null];
		}

		$pieces = preg_split(
			'~(%%|%[-+ 0\']*\d*(?:\.\d+)?[bcdeEfFgGosuxX])~',
			$format->value->value,
			-1,
			PREG_SPLIT_DELIM_CAPTURE,
		);
		if ($pieces === false) {
			return [null]; // @codeCoverageIgnore a PCRE runtime error
		}

		$result = [''];
		$argument = 1;
		foreach ($pieces as $index => $piece) {
			if ($index % 2 === 0) {
				$result = self::product($result, [$piece]);

				continue;
			}

			if ($piece === '%%') {
				$result = self::product($result, ['%']);

				continue;
			}

			$value = $call->args[$argument++] ?? null;
			$result = self::product(
				$result,
				$value instanceof Arg && preg_match('~s$~', $piece) === 1
					? $this->partsOrWildcard(
						$value->value,
						$entryClass,
						$lexicalClass,
						$file,
						$node,
						$depth + 1,
						$stack,
					)
					: [self::WILDCARD],
			);
		}

		return $result;
	}

	/**
	 * @param MethodCall|StaticCall $call
	 * @param array<string, true> $stack
	 * @return list<string|null>
	 */
	private function returnedParts(
		$call,
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		int $depth,
		array $stack
	): array
	{
		$target = $this->calls->resolve($call, $entryClass, $lexicalClass);
		if ($target === null) {
			return [null];
		}

		$file = $target->getFileName();
		$startLine = $target->getStartLine();
		if ($file === false || $startLine === false) {
			return [null];
		}

		$method = $this->summaries->methodNode(
			$file,
			$startLine,
			CallResolver::bodyName($target),
			$target->getDeclaringClass()->getName(),
		);
		$key = $file . ':' . $startLine;
		if ($method === null || $method->stmts === null || isset($stack[$key])) {
			return [null];
		}

		$this->readSet[] = $file;
		$declaring = $target->getDeclaringClass()->getName();
		$declaringClass = $this->reflectionProvider->hasClass($declaring)
			? $this->reflectionProvider->getClass($declaring)
			: $lexicalClass;
		$stack[$key] = true;

		$parts = [];
		foreach ((new NodeFinder())->findInstanceOf($method->stmts, Return_::class) as $return) {
			if ($return->expr === null || self::inClosure($method, $return)) {
				continue;
			}

			foreach ($this->parts(
				$return->expr,
				$entryClass,
				$declaringClass,
				$file,
				$method,
				$depth + 1,
				$stack,
			) as $part) {
				$parts[] = $part;
			}
		}

		return $parts === [] ? [null] : $parts;
	}

	/**
	 * The values of the assignments that may be the last writes of the variable before it is read; null when another
	 * write may be.
	 *
	 * @param Node\Stmt\ClassMethod|Node\Stmt\Function_|Closure|ArrowFunction $node
	 * @return list<Expr>|null
	 */
	private function assignedValues($node, Variable $variable, ClassReflection $lexicalClass): ?array
	{
		$effects = VariableEffects::of($node);
		$flow = $effects->flow();
		if (!is_string($variable->name) || !$flow->knows($variable)) {
			return null;
		}

		$writes = $flow->reachingWrites(
			$variable,
			$variable->name,
			$this->arguments->assumptions($effects, $variable->name, $lexicalClass, function (string $file): void {
				$this->readSet[] = $file;
			}),
			true,
		);
		if ($writes->getPartial() !== [] || $writes->getUndefined() !== Tier::NEVER) {
			return null;
		}

		$values = [];
		foreach ($writes->getEffects() as $effect) {
			$assign = $effect->getPoint()->getNode();
			if (
				$effect->getKind() !== VariableEffect::WRITE
				|| !$effect->getReason()->is(Reason::ASSIGN)
				|| !$assign instanceof Assign
				|| !$assign->var instanceof Variable
			) {
				return null;
			}

			$values[] = $assign->expr;
		}

		return $values === [] ? null : $values;
	}

	private static function inClosure(Node\Stmt\ClassMethod $method, Return_ $return): bool
	{
		$target = spl_object_id($return);
		foreach ((new NodeFinder())->find(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof Closure || $node instanceof ArrowFunction,
		) as $closure) {
			foreach ((new NodeFinder())->findInstanceOf([$closure], Return_::class) as $inner) {
				if (spl_object_id($inner) === $target) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param list<string|null> $left
	 * @param list<string|null> $right
	 * @return list<string|null>
	 */
	private static function product(array $left, array $right): array
	{
		$result = [];
		foreach ($left as $l) {
			foreach ($right as $r) {
				$result[] = $l === null || $r === null ? null : $l . $r;
				if (count($result) > 32) {
					return [null];
				}
			}
		}

		return $result;
	}

}
