<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use function array_keys;
use function count;
use function is_array;
use function is_string;
use function preg_match;
use function strcasecmp;

/**
 * What a function or method does with a component it takes as a parameter, read from its body and the bodies it hands
 * the component on to.
 */
final class HandedUses
{

	private const DEPTH = 5;

	private Parser $parser;

	private Callees $callees;

	private Bindings $bindings;

	public function __construct(Parser $parser, Callees $callees)
	{
		$this->parser = $parser;
		$this->callees = $callees;
		$this->bindings = new Bindings($parser);
	}

	/**
	 * @param int|string $argument the position or the name of the argument
	 * @return list<HandedUse>
	 */
	public function of(Callee $callee, $argument, Scope $scope): array
	{
		$files = [];
		$uses = $this->uses($callee, $argument, 0, $files, []);
		foreach (array_keys($files) as $file) {
			if ($scope instanceof DependencyTracker && $file !== $scope->getFile()) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		return $uses;
	}

	/**
	 * @param int|string $argument
	 * @param array<string, true> $files
	 * @param array<string, int> $entered the length of the path to the component by the callee and its argument
	 * @return list<HandedUse>
	 */
	private function uses(Callee $callee, $argument, int $length, array &$files, array $entered): array
	{
		$file = $callee->getFile();
		$class = $callee->getDeclaringClass();
		if ($file === null || ($class !== null && preg_match('~^Nette\\\\~', $class) === 1)) {
			return [];
		}

		$key = $callee->describe() . ' ' . $argument;
		if (($entered[$key] ?? null) === $length) {
			// A call of itself does with the same component what is read already.
			return [];
		}

		if (isset($entered[$key]) || count($entered) > self::DEPTH) {
			return [HandedUse::unseen()];
		}

		$entered[$key] = $length;
		$files[$file] = true;
		$body = $this->body($callee, $file);
		$parameter = $body === null ? null : self::parameter($body, $argument);
		if ($body === null || $parameter === null) {
			return [HandedUse::unseen()];
		}

		$uses = [];
		foreach ((new NodeFinder())->find((array) $body->getStmts(), static fn (): bool => true) as $node) {
			foreach ($this->ofNode($node, $callee, $file, $parameter, $length, $files, $entered) as $use) {
				$uses[] = $use;
			}
		}

		return $uses;
	}

	/**
	 * @param array<string, true> $files
	 * @param array<string, int> $entered
	 * @return list<HandedUse>
	 */
	private function ofNode(
		Node $node,
		Callee $callee,
		string $file,
		string $parameter,
		int $length,
		array &$files,
		array $entered
	): array
	{
		$uses = [];
		foreach (ActionSites::of($node) as $site) {
			$path = $this->path($site->getReceiver(), $file, $parameter, 0);
			if ($path !== null && $site->getAction() !== null && !$this->bindings->ofFile($file)->isReadLater($site)) {
				$uses[] = new HandedUse(
					$site->getAction(),
					$site->isNamed() ? [...$path, ...self::names($site->getName())] : $path,
					$site,
				);
			}
		}

		if ($node instanceof Assign && $node->var instanceof PropertyFetch) {
			return $this->path($node->expr, $file, $parameter, 0) === null ? $uses : [...$uses, HandedUse::unseen()];
		}

		if (!$node instanceof Expr\CallLike) {
			return $uses;
		}

		foreach (ActionSites::arguments($node) as $position => $argument) {
			$path = $this->path($argument, $file, $parameter, 0);
			if ($path === null) {
				continue;
			}

			$next = $this->callees->ofNamed($node, $callee->getClass());
			if ($next === null) {
				if (!self::isNettesCall($node)) {
					$uses[] = HandedUse::unseen()->below($path);
				}

				continue;
			}

			foreach ($this->uses($next, $position, $length + count($path), $files, $entered) as $use) {
				$uses[] = $use->below($path);
			}
		}

		return $uses;
	}

	/**
	 * Whether the call is of a method of the component model by its name, which its site judges.
	 */
	private static function isNettesCall(Expr\CallLike $call): bool
	{
		return $call instanceof MethodCall
			&& $call->name instanceof Identifier
			&& MemberActions::ofMethod($call->name->toLowerString()) !== null;
	}

	/**
	 * The path from the parameter to the component of an expression.
	 *
	 * @return list<string|null>|null null where it is not read from the parameter
	 */
	private function path(Expr $expr, string $file, string $parameter, int $depth): ?array
	{
		if ($depth > self::DEPTH) {
			return null;
		}

		$depth++;
		if ($expr instanceof Variable) {
			$bound = $this->bindings->ofFile($file)->of($expr);
			if ($bound === FileBindings::PARAMETER) {
				return $expr->name === $parameter ? [] : null;
			}

			foreach (is_array($bound) ? $bound : [] as $value) {
				$path = $this->path($value, $file, $parameter, $depth);
				if ($path !== null) {
					return $path;
				}
			}

			return null;
		}

		if ($expr instanceof ArrayDimFetch) {
			return $this->below($expr->var, $expr->dim, $file, $parameter, $depth);
		}

		if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
			return null;
		}

		$name = $expr->name->toLowerString();
		$arguments = ActionSites::arguments($expr);
		if (
			$name === 'getcomponent'
			|| $name === 'offsetget'
			|| ($name !== 'addcomponent' && MemberActions::ofMethod($name) === Action::ADD)
		) {
			return $this->below($expr->var, $arguments[0] ?? $arguments['name'] ?? null, $file, $parameter, $depth);
		}

		return preg_match('~^(?:set|add|reset)~', $name) === 1
			? $this->path($expr->var, $file, $parameter, $depth)
			: null;
	}

	/**
	 * @return list<string|null>|null
	 */
	private function below(Expr $container, ?Expr $name, string $file, string $parameter, int $depth): ?array
	{
		$path = $this->path($container, $file, $parameter, $depth);

		return $path === null ? null : [...$path, ...self::names($name)];
	}

	/**
	 * @return list<string|null>
	 */
	private static function names(?Expr $name): array
	{
		$literal = ComponentPath::offsetName($name);

		return $literal === null ? [null] : ComponentPath::split($literal);
	}

	private function body(Callee $callee, string $file): ?FunctionLike
	{
		$class = $callee->getDeclaringClass();
		$name = $callee->getName();
		$finder = new NodeFinder();
		$nodes = $this->parser->parseFile($file);
		if ($class === null) {
			$function = $finder->findFirst(
				$nodes,
				static fn (Node $node): bool => $node instanceof Function_
					&& strcasecmp(DeclaredNames::ofFunction($node), $name) === 0,
			);

			return $function instanceof Function_ ? $function : null;
		}

		$declaration = $finder->findFirst(
			$nodes,
			static fn (Node $node): bool => $node instanceof ClassLike
				&& strcasecmp(DeclaredNames::ofClass($node) ?? '', $class) === 0,
		);

		$method = $declaration instanceof ClassLike ? $declaration->getMethod($name) : null;

		return $method instanceof ClassMethod && $method->stmts !== null ? $method : null;
	}

	/**
	 * @param int|string $argument
	 */
	private static function parameter(FunctionLike $body, $argument): ?string
	{
		foreach ($body->getParams() as $position => $param) {
			$name = $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : null;
			if ($name !== null && !$param->variadic && ($position === $argument || $name === $argument)) {
				return $name;
			}
		}

		return null;
	}

}
