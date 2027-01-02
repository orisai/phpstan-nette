<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Support\PhpDocTags;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use function array_keys;
use function array_shift;
use function array_splice;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function spl_object_id;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

/**
 * What one first-party file outside the render paths does with objects of the classes it names: the classes it creates
 * and exposes, and each use of a value with its receiver classes as far as the file declares them, `?` when it does not.
 *
 * @phpstan-type Use array{kind: 'read'|'write'|'call'|'return'|'attach'|'other', member: string|null, classes: list<string>, line: int, class: string|null, method: string|null, variable: string|null, receivers: list<string>, flow: 'attached'|'fresh'|'open'|null, fresh: string|null}
 * @phpstan-type TemplateWrite array{names: list<string>, owners: list<string>}
 * @phpstan-type ParameterWrite array{names: list<string>, classes: list<string>}
 * @phpstan-type ReturnType array{class: string, inClass: string|null, method: string, private: bool}
 * @phpstan-type HandedOn array{owners: list<string>, callee: string}
 * @phpstan-type Facts array{named: array<string, true>, typeNames: array<string, true>, creations: list<Creation>, returnTypes: list<ReturnType>, uses: list<Use>, templateWrites: list<TemplateWrite>, templatesHandedOn: list<HandedOn>, parameterWrites: array<string, list<ParameterWrite>>, parametersPassed: array<string, array<string, true>>, passesItself: array<string, true>, changesAction: bool}
 * @phpstan-type Creation array{kind: 'new'|'class'|'static', class: string, line: int, inClass: string|null, method: string|null}
 */
final class FileUses
{

	public const TEMPLATE = '#template';

	public const UNKNOWN = '?';

	/** The name of a written variable the code does not spell. */
	public const ANY_NAME = '*';

	private const TEMPLATE_GETTERS = ['template', 'gettemplate', 'createtemplate'];

	/** Methods of the component model selecting existing components by a class name, which creates no object. */
	private const CLASS_FILTERS = ['getcomponents', 'lookup', 'lookuppath', 'monitor', 'unmonitor'];

	/** The key prefix of a local's template owners among the variables of a body. */
	private const OWNERS = '#owners:';

	/** The key prefix of the classes of a local holding a member of `$this` only reflection or the component's factory types. */
	private const HELD = '#held:';

	/** The prefix of an owner standing for those of what a property or a method of `$this` holds or returns. */
	private const STORED = '#stored:';

	/** The key prefix marking a parameter among the variables of a body. */
	private const PARAMETER = '#parameter:';

	/** @var array<string, true> */
	private array $named = [];

	/** @var array<string, true> */
	private array $typeNames = [];

	/** @var list<Creation> */
	private array $creations = [];

	/** @var list<ReturnType> */
	private array $returnTypes = [];

	/** @var list<Use> */
	private array $uses = [];

	/** @var list<TemplateWrite> */
	private array $templateWrites = [];

	/** @var list<HandedOn> */
	private array $templatesHandedOn = [];

	/** @var array<string, list<ParameterWrite>> */
	private array $parameterWrites = [];

	/** @var array<string, array<string, true>> */
	private array $parametersPassed = [];

	private string $namespace = '';

	/** @var array<string, string> */
	private array $imports = [];

	/** @var array<string, list<string>> */
	private array $properties = [];

	/** @var array<string, list<string>> */
	private array $methodReturns = [];

	/** @var array<string, list<string>> the owners of the templates the class keeps in a property or returns, by STORED */
	private array $stored = [];

	/** @var array<int, true> */
	private array $writeTargets = [];

	/** @var array<int, list<string>> */
	private array $attachedTo = [];

	/** @var array<int, array{AttachmentFlow::ATTACHED|AttachmentFlow::FRESH|AttachmentFlow::OPEN, string|null}> */
	private array $renders = [];

	/** @var array<string, true> */
	private array $passesItself = [];

	private bool $changesAction = false;

	/** @var array<int, true> */
	private array $classFilters = [];

	/**
	 * @param array<Node> $ast
	 */
	public static function of(array $ast): self
	{
		$uses = new self();
		$uses->statements($ast);
		$uses->named += $uses->typeNames;

		return $uses;
	}

	/**
	 * @param Facts $facts
	 */
	public static function fromFacts(array $facts): self
	{
		$uses = new self();
		$uses->named = $facts['named'];
		$uses->typeNames = $facts['typeNames'];
		$uses->creations = $facts['creations'];
		$uses->returnTypes = $facts['returnTypes'];
		$uses->uses = $facts['uses'];
		$uses->templateWrites = $facts['templateWrites'];
		$uses->templatesHandedOn = $facts['templatesHandedOn'];
		$uses->parameterWrites = $facts['parameterWrites'];
		$uses->parametersPassed = $facts['parametersPassed'];
		$uses->passesItself = $facts['passesItself'];
		$uses->changesAction = $facts['changesAction'];

		return $uses;
	}

	/**
	 * @return Facts everything the public methods answer from
	 */
	public function toFacts(): array
	{
		return [
			'named' => $this->named,
			'typeNames' => $this->typeNames,
			'creations' => $this->creations,
			'returnTypes' => $this->returnTypes,
			'uses' => $this->uses,
			'templateWrites' => $this->templateWrites,
			'templatesHandedOn' => $this->templatesHandedOn,
			'parameterWrites' => $this->parameterWrites,
			'parametersPassed' => $this->parametersPassed,
			'passesItself' => $this->passesItself,
			'changesAction' => $this->changesAction,
		];
	}

	public function names(string $class): bool
	{
		return isset($this->named[strtolower($class)]);
	}

	public function namesInType(string $class): bool
	{
		return isset($this->typeNames[strtolower($class)]);
	}

	/**
	 * @return list<Creation>
	 */
	public function creations(): array
	{
		return $this->creations;
	}

	/**
	 * @return list<ReturnType>
	 */
	public function returnTypes(): array
	{
		return $this->returnTypes;
	}

	/**
	 * @return list<Use>
	 */
	public function uses(): array
	{
		return $this->uses;
	}

	/**
	 * The variables written on the template of another object, each with the classes of the object as far as the file
	 * declares them.
	 *
	 * @return list<TemplateWrite>
	 */
	public function templateWrites(): array
	{
		return $this->templateWrites;
	}

	/**
	 * The templates of another object handed to a call.
	 *
	 * @return list<HandedOn> the classes of the object and the lowercase name of the
	 *   function or method, `__construct` for a new object
	 */
	public function templatesHandedOn(): array
	{
		return $this->templatesHandedOn;
	}

	/**
	 * What the functions and methods of the name write on a parameter, as on a template.
	 *
	 * @return list<ParameterWrite> each with the declared classes of the parameter
	 */
	public function parameterWrites(string $lowercaseFunction): array
	{
		return $this->parameterWrites[$lowercaseFunction] ?? [];
	}

	/**
	 * The lowercase names of what the functions and methods of the name call with a parameter.
	 *
	 * @return list<string>
	 */
	public function parametersPassedTo(string $lowercaseFunction): array
	{
		return array_keys($this->parametersPassed[$lowercaseFunction] ?? []);
	}

	/**
	 * Whether code of the class hands `$this` on as a value (an argument, an assigned or a stored value), so an object
	 * of it may attach itself.
	 */
	public function passesItself(string $class): bool
	{
		return isset($this->passesItself[strtolower($class)]);
	}

	/**
	 * Whether the file calls changeAction() or switch() on another object than `$this`, setting a presenter's action
	 * from outside its own code.
	 */
	public function changesAction(): bool
	{
		return $this->changesAction;
	}

	/**
	 * @param array<Node> $nodes
	 */
	private function statements(array $nodes): void
	{
		$script = [];
		foreach ($nodes as $node) {
			if (!$node instanceof Stmt\Namespace_) {
				$script[] = $node;
			}
		}

		$this->flow($script);
		foreach ($nodes as $node) {
			if ($node instanceof Stmt\Namespace_) {
				$this->namespace = $node->name === null ? '' : $node->name->toString();
				$this->imports = [];
				$this->statements($node->stmts);
			} elseif ($node instanceof Stmt\Use_ || $node instanceof Stmt\GroupUse) {
				$prefix = $node instanceof Stmt\GroupUse ? $node->prefix->toString() . '\\' : '';
				foreach ($node->uses as $use) {
					$name = $prefix . $use->name->toString();
					$alias = $use->alias === null ? $use->name->getLast() : $use->alias->toString();
					$this->imports[strtolower($alias)] = $name;
				}
			} elseif ($node instanceof Stmt\ClassLike) {
				$this->classLike($node);
			} elseif ($node instanceof Stmt\Function_) {
				$this->functionLike($node, null, $node->name->toString(), false);
			} elseif ($node instanceof Node) {
				$this->body([$node], [], null, null, $node);
			}
		}
	}

	private function classLike(Stmt\ClassLike $node): void
	{
		$class = DeclaredNames::ofClass($node);
		$outer = [$this->properties, $this->methodReturns, $this->stored];
		$writes = count($this->templateWrites);
		$handed = count($this->templatesHandedOn);
		$this->properties = [];
		$this->methodReturns = [];
		$this->stored = [];
		foreach ($node->stmts as $stmt) {
			if ($stmt instanceof Stmt\Property) {
				$types = $this->typeOf($stmt->type, $stmt->getDocComment(), PhpDocTags::Var, null);
				foreach ($stmt->props as $property) {
					$this->properties[$property->name->toLowerString()] = $types;
				}
			} elseif ($stmt instanceof Stmt\ClassMethod) {
				$this->methodReturns[$stmt->name->toLowerString()] = $this->typeOf(
					$stmt->returnType,
					$stmt->getDocComment(),
					PhpDocTags::Return,
					null,
				);
				foreach ($stmt->params as $param) {
					if ($param->flags !== 0 && $param->var instanceof Expr\Variable && is_string($param->var->name)) {
						$this->properties[strtolower($param->var->name)] = $this->typeOf(
							$param->type,
							null,
							PhpDocTags::Var,
							null,
						);
					}
				}
			}
		}

		foreach ($node->stmts as $stmt) {
			if ($stmt instanceof Stmt\ClassMethod) {
				$this->functionLike($stmt, $class, $stmt->name->toString(), $stmt->isPrivate());
			} elseif (!$stmt instanceof Stmt\Property) {
				$this->body([$stmt], [], $class, null, $stmt);
			}
		}

		foreach (array_splice($this->templateWrites, $writes) as $write) {
			$write['owners'] = $this->unstored($write['owners']);
			if ($write['owners'] !== []) {
				$this->templateWrites[] = $write;
			}
		}

		foreach (array_splice($this->templatesHandedOn, $handed) as $handedOn) {
			$handedOn['owners'] = $this->unstored($handedOn['owners']);
			if ($handedOn['owners'] !== []) {
				$this->templatesHandedOn[] = $handedOn;
			}
		}

		[$this->properties, $this->methodReturns, $this->stored] = $outer;
	}

	/**
	 * The owners with each standing for what the class stores replaced by the owners of that.
	 *
	 * @param list<string> $owners
	 * @return list<string>
	 */
	private function unstored(array $owners): array
	{
		$found = [];
		$visited = [];
		while ($owners !== []) {
			$owner = array_shift($owners);
			if (strncmp($owner, self::STORED, strlen(self::STORED)) !== 0) {
				$found = self::union($found, [$owner]);
			} elseif (!isset($visited[$owner])) {
				$visited[$owner] = true;
				$owners = [...$owners, ...$this->stored[$owner] ?? []];
			}
		}

		return $found;
	}

	/**
	 * @param Stmt\Function_|Stmt\ClassMethod|Expr\Closure|Expr\ArrowFunction $node
	 * @param array<string, list<string>> $outer
	 */
	private function functionLike(
		FunctionLike $node,
		?string $class,
		?string $method,
		bool $private,
		array $outer = []
	): void
	{
		$doc = $node->getDocComment();
		foreach ($this->typeOf($node->getReturnType(), $doc, PhpDocTags::Return, null) as $returned) {
			if ($method !== null) {
				$this->returnTypes[] = ['class' => $returned, 'inClass' => $class, 'method' => $method, 'private' => $private];
			}
		}

		$variables = $node instanceof Expr\ArrowFunction ? $outer : [];
		if ($node instanceof Expr\Closure) {
			foreach ($node->uses as $use) {
				if (is_string($use->var->name) && isset($outer[$use->var->name])) {
					$variables[$use->var->name] = $outer[$use->var->name];
				}

				foreach ([self::OWNERS, self::HELD, self::PARAMETER] as $prefix) {
					if (is_string($use->var->name) && isset($outer[$prefix . $use->var->name])) {
						$variables[$prefix . $use->var->name] = $outer[$prefix . $use->var->name];
					}
				}
			}
		}

		foreach ($node->getParams() as $param) {
			if ($param->var instanceof Expr\Variable && is_string($param->var->name)) {
				$variables[$param->var->name] = $this->typeOf($param->type, $doc, PhpDocTags::Param, $param->var->name);
				$variables[self::PARAMETER . $param->var->name] = $variables[$param->var->name];
			}
		}

		$statements = $node instanceof Expr\ArrowFunction ? [$node->expr] : ($node->getStmts() ?? []);
		if ($node instanceof Stmt\Function_ || $node instanceof Stmt\ClassMethod) {
			$this->flow($statements);
		}

		$this->collectVariables($statements, $variables, $class);
		$this->body($statements, $variables, $class, $method, $node);
	}

	/**
	 * @param array<Node> $statements
	 */
	private function flow(array $statements): void
	{
		$flow = AttachmentFlow::of($statements);
		$this->renders += $flow->renders();
	}

	/**
	 * Collects the classes each variable of a body may hold: its declared types and the classes it is assigned from,
	 * unknown when neither names one.
	 *
	 * @param array<Node> $nodes
	 * @param array<string, list<string>> $variables
	 */
	private function collectVariables(array $nodes, array &$variables, ?string $class): void
	{
		foreach ($nodes as $node) {
			if ($node instanceof FunctionLike && !$node instanceof Expr\ArrowFunction) {
				continue;
			}

			foreach ($node->getComments() as $comment) {
				if ($comment instanceof Doc) {
					foreach ($this->docTypes($comment->getText(), PhpDocTags::Var) as $name => $types) {
						$variables[$name] = self::union($variables[$name] ?? [], $types);
					}
				}
			}

			if (
				($node instanceof Expr\Assign || $node instanceof Expr\AssignRef)
				&& $node->var instanceof Expr\Variable
				&& is_string($node->var->name)
			) {
				$classes = $this->classesOf($node->expr, $variables);
				if ($classes !== [self::UNKNOWN]) {
					$variables[$node->var->name] = self::union($variables[$node->var->name] ?? [], $classes);
				} else {
					$held = self::HELD . $node->var->name;
					$variables[$held] = self::union(
						$variables[$held] ?? [],
						$this->objectClasses($node->expr, $variables, $class),
					);
				}

				$owners = $this->heldOwners($node->expr, $variables, $class);
				if ($owners !== [] || in_array(self::TEMPLATE, $classes, true)) {
					$variables[self::OWNERS . $node->var->name] = self::union(
						$variables[self::OWNERS . $node->var->name] ?? [],
						$owners,
					);
				}
			} elseif (
				($node instanceof Expr\Assign || $node instanceof Expr\AssignRef)
				&& $node->var instanceof Expr\ArrayDimFetch
			) {
				$array = self::arrayOf($node->var);
				$owners = $array instanceof Expr\Variable && is_string($array->name)
					? $this->heldOwners($node->expr, $variables, $class)
					: [];
				if ($owners !== []) {
					$variables[self::OWNERS . $array->name] = self::union(
						$variables[self::OWNERS . $array->name] ?? [],
						$owners,
					);
				}
			}

			$this->collectVariables(self::children($node), $variables, $class);
		}
	}

	/**
	 * @param list<string> $classes
	 * @param list<string> $more
	 * @return list<string>
	 */
	private static function union(array $classes, array $more): array
	{
		foreach ($more as $class) {
			if (!in_array($class, $classes, true)) {
				$classes[] = $class;
			}
		}

		return $classes;
	}

	/**
	 * @param array<Node> $nodes
	 * @param array<string, list<string>> $variables
	 */
	private function body(array $nodes, array $variables, ?string $class, ?string $method, Node $parent): void
	{
		foreach ($nodes as $node) {
			if ($node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction) {
				$this->functionLike($node, $class, $method, true, $variables);

				continue;
			}

			if ($node instanceof Stmt\ClassLike) {
				$this->classLike($node);

				continue;
			}

			$this->record($node, $parent, $variables, $class, $method);
			$this->recordStored($node, $variables, $class, $method);
			$this->recordTemplateWrite($node, $variables, $class, $method);
			$this->recordHandedOn($node, $variables, $class, $method);
			$this->body(self::children($node), $variables, $class, $method, $node);
		}
	}

	/**
	 * @param array<string, list<string>> $variables
	 */
	private function record(Node $node, Node $parent, array $variables, ?string $class, ?string $method): void
	{
		if ($node instanceof Name) {
			$this->named[strtolower($node->toString())] = true;
		}

		if ($node instanceof Expr\Assign || $node instanceof Expr\AssignRef || $node instanceof Expr\AssignOp) {
			$this->writeTargets[spl_object_id($node->var)] = true;
		}

		if (
			($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
			&& $node->name instanceof Identifier
			&& in_array($node->name->toLowerString(), ['changeaction', 'switch'], true)
			&& !($node->var instanceof Expr\Variable && $node->var->name === 'this')
		) {
			$this->changesAction = true;
		}

		if (
			$node instanceof Expr\Variable
			&& $node->name === 'this'
			&& $class !== null
			&& self::handsOn($node, $parent)
		) {
			$this->passesItself[strtolower($class)] = true;
		}

		if (
			$node instanceof Expr\MethodCall
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'addcomponent'
			&& isset($node->args[0])
			&& $node->args[0] instanceof Node\Arg
		) {
			$this->attachedTo[spl_object_id($node->args[0]->value)] = $node->var instanceof Expr\Variable
				&& $node->var->name === 'this'
				? ($class === null ? [self::UNKNOWN] : [strtolower($class)])
				: $this->classesOf($node->var, $variables);
		}

		if (
			($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
			&& $node->name instanceof Identifier
			&& in_array($node->name->toLowerString(), self::CLASS_FILTERS, true)
		) {
			foreach ($node->args as $arg) {
				if ($arg instanceof Node\Arg) {
					$this->classFilters[spl_object_id($arg->value)] = true;
				}
			}
		}

		if ($node instanceof Expr\Instanceof_ && $node->class instanceof Name) {
			$this->typeNames[strtolower($node->class->toString())] = true;
		}

		if (
			($node instanceof Expr\New_ || $node instanceof Expr\StaticCall)
			&& $node->class instanceof Name
			|| $node instanceof Expr\ClassConstFetch
			&& $node->class instanceof Name
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'class'
			&& !isset($this->classFilters[spl_object_id($node)])
		) {
			$this->creations[] = [
				'kind' => $node instanceof Expr\New_ ? 'new' : ($node instanceof Expr\StaticCall ? 'static' : 'class'),
				'class' => strtolower($node->class->toString()),
				'line' => $node->getStartLine(),
				'inClass' => $class,
				'method' => $method,
			];
		}

		if (!$node instanceof Expr || !self::isValue($node)) {
			return;
		}

		$classes = $this->classesOf($node, $variables);
		if ($classes === []) {
			return;
		}

		$receivers = $this->attachedTo[spl_object_id($node)] ?? null;
		$use = $receivers !== null ? ['attach', null] : $this->useOf($node, $parent);
		if ($use === null) {
			return;
		}

		$flow = null;
		$fresh = null;
		if ($use[0] === 'call' && strncmp((string) $use[1], 'render', 6) === 0) {
			[$flow, $fresh] = $node instanceof Expr\New_ && $node->class instanceof Name
				? [AttachmentFlow::FRESH, $node->class->toLowerString()]
				: $this->renders[spl_object_id($node)] ?? [AttachmentFlow::OPEN, null];
		}

		$this->uses[] = [
			'kind' => $use[0],
			'member' => $use[1],
			'classes' => $classes,
			'line' => $node->getStartLine(),
			'class' => $class,
			'method' => $method,
			'variable' => $node instanceof Expr\Variable && is_string($node->name) ? $node->name : null,
			'receivers' => $receivers ?? [],
			'flow' => $flow,
			'fresh' => $fresh,
		];
	}

	/**
	 * The classes of the object whose template property or getter gives the template, as a local holding it keeps them:
	 * none for `$this`'s own and a created template, `?` for one of an object or a local of no known class.
	 *
	 * @param array<string, list<string>> $variables
	 * @return list<string>
	 */
	private function templateOwners(Expr $node, array $variables, ?string $class): array
	{
		if ($node instanceof Expr\Variable) {
			return is_string($node->name) ? $variables[self::OWNERS . $node->name] ?? [self::UNKNOWN] : [self::UNKNOWN];
		}

		if (
			!$node instanceof Expr\PropertyFetch
			&& !$node instanceof Expr\NullsafePropertyFetch
			&& !$node instanceof Expr\MethodCall
			&& !$node instanceof Expr\NullsafeMethodCall
			&& !$node instanceof Expr\StaticCall
			|| !$node->name instanceof Identifier
		) {
			return [self::UNKNOWN]; // @codeCoverageIgnore classesOf() gives a template only for a named fetch or call
		}

		$name = $node->name->toLowerString();
		if (
			$name === 'createtemplate'
			|| $node instanceof Expr\StaticCall
				&& $node->class instanceof Name
				&& in_array($node->class->toLowerString(), ['self', 'static', 'parent'], true)
			|| !$node instanceof Expr\StaticCall && $node->var instanceof Expr\Variable && $node->var->name === 'this'
		) {
			return [];
		}

		if ($node instanceof Expr\StaticCall) {
			return [self::UNKNOWN];
		}

		return in_array($name, self::TEMPLATE_GETTERS, true)
			? $this->objectClasses($node->var, $variables, $class)
			: [self::UNKNOWN];
	}

	/**
	 * The owners of the templates an expression is or holds as an array.
	 *
	 * @param array<string, list<string>> $variables
	 * @return list<string>
	 */
	private function heldOwners(Expr $node, array $variables, ?string $class): array
	{
		if (in_array(self::TEMPLATE, $this->classesOf($node, $variables), true)) {
			return $this->templateOwners($node, $variables, $class);
		}

		if ($node instanceof Expr\Array_) {
			$owners = [];
			foreach ($node->items as $item) {
				$owners = self::union($owners, $this->heldOwners($item->value, $variables, $class));
			}

			return $owners;
		}

		$held = self::arrayOf($node);
		if ($held instanceof Expr\Variable) {
			return is_string($held->name) ? $variables[self::OWNERS . $held->name] ?? [] : [];
		}

		$stored = self::storedIn($held, $class);

		return $stored === null ? [] : [$stored];
	}

	private static function arrayOf(Expr $element): Expr
	{
		while ($element instanceof Expr\ArrayDimFetch) {
			$element = $element->var;
		}

		return $element;
	}

	/**
	 * The owner standing for those of the templates a property or a method of `$this` holds or returns.
	 */
	private static function storedIn(Expr $node, ?string $class): ?string
	{
		$member = self::ownMember($node, null, $class)[0] ?? null;

		return $member === null ? null : self::STORED . $member;
	}

	/**
	 * @param array<string, list<string>> $variables
	 */
	private function recordStored(Node $node, array $variables, ?string $class, ?string $method): void
	{
		$stored = null;
		$value = null;
		if ($node instanceof Expr\Assign || $node instanceof Expr\AssignRef) {
			$target = self::arrayOf($node->var);
			$stored = $target instanceof Expr\PropertyFetch ? self::storedIn($target, $class) : null;
			$value = $node->expr;
		} elseif ($node instanceof Stmt\Return_ && $class !== null && $method !== null) {
			$stored = self::STORED . $class . '::' . strtolower($method);
			$value = $node->expr;
		}

		$owners = $stored === null || $value === null ? [] : $this->heldOwners($value, $variables, $class);
		if ($owners !== []) {
			$this->stored[$stored] = self::union($this->stored[$stored] ?? [], $owners);
		}
	}

	/**
	 * The classes of an object as far as the file tells, a member of `$this` it does not type left to reflection.
	 *
	 * @param array<string, list<string>> $variables
	 * @return non-empty-list<string>
	 */
	private function objectClasses(Expr $node, array $variables, ?string $class): array
	{
		$component = self::ownComponentName($node);
		$classes = $component === null
			? $this->classesOf($node, $variables)
			: $this->methodReturns['createcomponent' . strtolower($component)] ?? [];
		if ($classes === [] || $classes === [self::UNKNOWN]) {
			$classes = $node instanceof Expr\Variable && is_string($node->name)
				? $variables[self::HELD . $node->name] ?? []
				: self::ownMember($node, $component, $class);
		}

		return $classes === [] ? [self::UNKNOWN] : $classes;
	}

	/**
	 * The name of a component `$this['name']` or `$this->getComponent('name')` reads of the class's own, null for
	 * another value.
	 */
	private static function ownComponentName(Expr $node): ?string
	{
		$name = null;
		if ($node instanceof Expr\ArrayDimFetch && $node->dim instanceof Node\Scalar\String_) {
			$name = $node->dim->value;
		} elseif (
			$node instanceof Expr\MethodCall
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'getcomponent'
			&& ($node->args[0] ?? null) instanceof Node\Arg
			&& $node->args[0]->value instanceof Node\Scalar\String_
		) {
			$name = $node->args[0]->value->value;
		}

		return $name !== null
			&& preg_match('~^\\w+$~', $name) === 1
			&& $node->var instanceof Expr\Variable
			&& $node->var->name === 'this'
			? $name
			: null;
	}

	/**
	 * The class the file leaves to reflection of a member of `$this`: "class::method" of a component's factory or of a
	 * called method, "class::$property" of a property.
	 *
	 * @return list<string>
	 */
	private static function ownMember(Expr $node, ?string $component, ?string $class): array
	{
		if ($class === null) {
			return [];
		}

		if ($component !== null) {
			return [$class . '::createcomponent' . strtolower($component)];
		}

		if (
			!$node instanceof Expr\MethodCall
			&& !$node instanceof Expr\NullsafeMethodCall
			&& !$node instanceof Expr\PropertyFetch
			&& !$node instanceof Expr\NullsafePropertyFetch
			|| !$node->name instanceof Identifier
			|| !$node->var instanceof Expr\Variable
			|| $node->var->name !== 'this'
		) {
			return [];
		}

		return [$class . '::' . (
			$node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall
				? $node->name->toLowerString()
				: '$' . $node->name->toString()
		)];
	}

	/**
	 * @param array<string, list<string>> $variables
	 */
	private function recordTemplateWrite(Node $node, array $variables, ?string $class, ?string $method): void
	{
		[$receiver, $names] = self::writtenOn($node);
		if ($receiver === null || $names === []) {
			return;
		}

		$owners = $this->heldOwners($receiver, $variables, $class);
		if ($owners !== []) {
			$this->templateWrites[] = ['names' => $names, 'owners' => $owners];
		}

		if (in_array(self::TEMPLATE, $this->classesOf($receiver, $variables), true)) {
			return;
		}

		if (
			$method !== null
			&& $receiver instanceof Expr\Variable
			&& is_string($receiver->name)
			&& isset($variables[self::PARAMETER . $receiver->name])
		) {
			$this->parameterWrites[strtolower($method)][] = [
				'names' => $names,
				'classes' => $variables[self::PARAMETER . $receiver->name],
			];
		}
	}

	/**
	 * The object a node writes template variables on and their names, ANY_NAME for one not spelled: a property or an
	 * element of one assigned, `add()` and `setParameters()`.
	 *
	 * @return array{Expr|null, list<string>}
	 */
	private static function writtenOn(Node $node): array
	{
		if ($node instanceof Expr\Assign || $node instanceof Expr\AssignRef || $node instanceof Expr\AssignOp) {
			$target = $node->var;
			while ($target instanceof Expr\ArrayDimFetch) {
				$target = $target->var;
			}

			return $target instanceof Expr\PropertyFetch || $target instanceof Expr\NullsafePropertyFetch
				? [$target->var, [$target->name instanceof Identifier ? $target->name->toString() : self::ANY_NAME]]
				: [null, []];
		}

		$argument = $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall
			? $node->args[0] ?? null
			: null;
		if (
			!$node instanceof Expr\MethodCall && !$node instanceof Expr\NullsafeMethodCall
			|| !$node->name instanceof Identifier
			|| !$argument instanceof Node\Arg
		) {
			return [null, []];
		}

		$method = $node->name->toLowerString();
		$names = [];
		if ($method === 'add') {
			$names[] = $argument->value instanceof Node\Scalar\String_ ? $argument->value->value : self::ANY_NAME;
		} elseif ($method === 'setparameters') {
			foreach ($argument->value instanceof Expr\Array_ ? $argument->value->items : [null] as $item) {
				if ($item !== null && $item->key instanceof Node\Scalar\String_) {
					$names[] = $item->key->value;
				} elseif ($item === null || $item->unpack || $item->key !== null) {
					$names[] = self::ANY_NAME;
				}
			}
		}

		$receiver = $node->var;
		while (
			$receiver instanceof Expr\MethodCall
			&& $receiver->name instanceof Identifier
			&& in_array($receiver->name->toLowerString(), ['add', 'setparameters', 'setfile'], true)
		) {
			$receiver = $receiver->var;
		}

		return [$receiver, $names];
	}

	/**
	 * @param array<string, list<string>> $variables
	 */
	private function recordHandedOn(Node $node, array $variables, ?string $class, ?string $method): void
	{
		$callee = null;
		if ($node instanceof Expr\New_) {
			$callee = '__construct';
		} elseif ($node instanceof Expr\FuncCall) {
			$callee = $node->name instanceof Name ? strtolower($node->name->getLast()) : null;
		} elseif (
			$node instanceof Expr\MethodCall
			|| $node instanceof Expr\NullsafeMethodCall
			|| $node instanceof Expr\StaticCall
		) {
			$callee = $node->name instanceof Identifier ? $node->name->toLowerString() : null;
		}

		if ($callee === null) {
			return;
		}

		foreach ($node->getRawArgs() as $argument) {
			if (!$argument instanceof Node\Arg) {
				continue;
			}

			$value = $argument->value;
			$owners = $this->heldOwners($value, $variables, $class);
			if ($owners !== []) {
				$this->templatesHandedOn[] = ['owners' => $owners, 'callee' => $callee];
			}

			if (
				!in_array(self::TEMPLATE, $this->classesOf($value, $variables), true)
				&& $method !== null
				&& $value instanceof Expr\Variable
				&& is_string($value->name)
				&& isset($variables[self::PARAMETER . $value->name])
			) {
				$this->parametersPassed[strtolower($method)][$callee] = true;
			}
		}
	}

	private static function handsOn(Expr\Variable $self, Node $parent): bool
	{
		return !(
			($parent instanceof Expr\PropertyFetch
				|| $parent instanceof Expr\NullsafePropertyFetch
				|| $parent instanceof Expr\MethodCall
				|| $parent instanceof Expr\NullsafeMethodCall)
				&& $parent->var === $self
			|| ($parent instanceof Expr\ClassConstFetch || $parent instanceof Expr\StaticPropertyFetch || $parent instanceof Expr\StaticCall)
				&& $parent->class === $self
			|| $parent instanceof Stmt\Return_
			|| $parent instanceof Expr\Instanceof_
			|| $parent instanceof Expr\BinaryOp\Identical
			|| $parent instanceof Expr\BinaryOp\NotIdentical
		);
	}

	private static function isValue(Expr $node): bool
	{
		return $node instanceof Expr\Variable && is_string($node->name) && $node->name !== 'this'
			|| $node instanceof Expr\New_
			|| ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch)
				&& $node->name instanceof Identifier
			|| ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall)
				&& $node->name instanceof Identifier;
	}

	/**
	 * @return array{'read'|'write'|'call'|'return'|'other', string|null}|null
	 */
	private function useOf(Expr $node, Node $parent): ?array
	{
		if (
			($parent instanceof Expr\PropertyFetch || $parent instanceof Expr\NullsafePropertyFetch)
			&& $parent->var === $node
		) {
			$name = $parent->name instanceof Identifier ? $parent->name->toString() : null;

			return [isset($this->writeTargets[spl_object_id($parent)]) ? 'write' : 'read', $name];
		}

		if (
			(
				$parent instanceof Expr\MethodCall
				|| $parent instanceof Expr\NullsafeMethodCall
			)
			&& $parent->var === $node
		) {
			return ['call', $parent->name instanceof Identifier ? $parent->name->toLowerString() : null];
		}

		if ($parent instanceof Stmt\Return_ || $parent instanceof Expr\ArrowFunction) {
			return ['return', null];
		}

		if (
			$parent instanceof Expr\Instanceof_
			|| $parent instanceof Expr\Isset_
			|| $parent instanceof Expr\Empty_
			|| $parent instanceof Expr\BinaryOp\Identical
			|| $parent instanceof Expr\BinaryOp\NotIdentical
			|| $parent instanceof Expr\BinaryOp\Coalesce && $parent->left === $node
			|| $parent instanceof Stmt\Expression
			|| ($parent instanceof Expr\Assign || $parent instanceof Expr\AssignRef || $parent instanceof Expr\AssignOp)
				&& $parent->var === $node
			|| ($parent instanceof Expr\Assign || $parent instanceof Expr\AssignRef)
				&& $parent->var instanceof Expr\Variable
		) {
			return null;
		}

		return ['other', null];
	}

	/**
	 * @param array<string, list<string>> $variables
	 * @return list<string>
	 */
	private function classesOf(Expr $node, array $variables): array
	{
		if ($node instanceof Expr\Variable) {
			return is_string($node->name) && $node->name !== 'this'
				? $variables[$node->name] ?? [self::UNKNOWN]
				: [];
		}

		if ($node instanceof Expr\New_) {
			return $node->class instanceof Name ? [strtolower($node->class->toString())] : [self::UNKNOWN];
		}

		if (
			!$node instanceof Expr\PropertyFetch
			&& !$node instanceof Expr\NullsafePropertyFetch
			&& !$node instanceof Expr\MethodCall
			&& !$node instanceof Expr\NullsafeMethodCall
			&& !$node instanceof Expr\StaticCall
			|| !$node->name instanceof Identifier
		) {
			return [self::UNKNOWN];
		}

		$name = $node->name->toLowerString();
		$onThis = $node instanceof Expr\StaticCall
			? $node->class instanceof Name && in_array($node->class->toLowerString(), ['self', 'static'], true)
			: $node->var instanceof Expr\Variable && $node->var->name === 'this';
		$declared = !$onThis ? [] : ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch
			? $this->properties[$name] ?? []
			: $this->methodReturns[$name] ?? []);
		if ($declared !== []) {
			return $declared;
		}

		if (in_array($name, self::TEMPLATE_GETTERS, true)) {
			return [self::TEMPLATE];
		}

		if (!$onThis) {
			if ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch) {
				return [self::UNKNOWN];
			}

			$receivers = $node instanceof Expr\StaticCall
				? ($node->class instanceof Name ? [strtolower($node->class->toString())] : [self::UNKNOWN])
				: $this->classesOf($node->var, $variables);
			$results = [];
			foreach ($receivers as $receiver) {
				if (in_array($receiver, [self::UNKNOWN, self::TEMPLATE], true) || strpos($receiver, '::') !== false) {
					return [self::UNKNOWN];
				}

				$results[] = $receiver . '::' . $name;
			}

			return $results === [] ? [self::UNKNOWN] : $results;
		}

		return [self::UNKNOWN];
	}

	/**
	 * @param list<string> $tags
	 * @return list<string>
	 */
	private function typeOf(?Node $type, ?Doc $doc, array $tags, ?string $variable): array
	{
		$types = [];
		if ($type !== null) {
			$this->typeNodes($type, $types);
		}

		if ($doc !== null) {
			$documented = $this->docTypes($doc->getText(), $tags);
			foreach ($documented[$variable ?? ''] ?? [] as $class) {
				$types[$class] = true;
			}
		}

		foreach (array_keys($types) as $class) {
			$this->typeNames[$class] = true;
		}

		return array_keys($types);
	}

	/**
	 * @param array<string, true> $types
	 */
	private function typeNodes(Node $type, array &$types): void
	{
		if ($type instanceof Name) {
			$types[strtolower($type->toString())] = true;
		} elseif ($type instanceof Node\NullableType) {
			$this->typeNodes($type->type, $types);
		} elseif ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
			foreach ($type->types as $member) {
				$this->typeNodes($member, $types);
			}
		}
	}

	/**
	 * @param list<string> $tags
	 * @return array<string, list<string>> the classes PHPDoc tags give, resolved by the file's imports, by variable
	 *   (`''` for a tag without one)
	 */
	private function docTypes(string $text, array $tags): array
	{
		$types = [];
		$matches = PhpDocTags::matches(
			$text,
			$tags,
			'\s+((?:[^\s$<({]|<[^>]*>|\([^)]*\)|\{[^}]*\})+)(?:\s+(?:\.\.\.)?\$(\w+))?',
		);
		foreach ($matches as $match) {
			$classes = [];
			preg_match_all('~(?<![\w\\\\:])\\\\?[A-Za-z_][\w\\\\]*+(?!::)~', $match[1], $words);
			foreach ($words[0] as $word) {
				$class = $this->resolve($word);
				$classes[$class] = true;
				$this->typeNames[$class] = true;
			}

			$types[$match[2] ?? ''] = array_keys($classes);
		}

		return $types;
	}

	private function resolve(string $word): string
	{
		if ($word[0] === '\\') {
			return strtolower(ltrim($word, '\\'));
		}

		$separator = strpos($word, '\\');
		$first = strtolower($separator === false ? $word : substr($word, 0, $separator));
		if (isset($this->imports[$first])) {
			return strtolower($this->imports[$first] . ($separator === false ? '' : substr($word, $separator)));
		}

		return strtolower(($this->namespace === '' ? '' : $this->namespace . '\\') . $word);
	}

	/**
	 * @return list<Node>
	 */
	private static function children(Node $node): array
	{
		$children = [];
		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$children[] = $child;
				}
			}
		}

		return $children;
	}

}
