<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Declarations\HandedTypeDescriptions;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Latte\Declarations\TemplateClassProperties;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use function array_keys;
use function array_map;
use function count;
use function implode;
use function is_string;
use function preg_match;
use function preg_replace;
use function sort;
use function sprintf;
use function strpbrk;
use function strtolower;
use const SORT_STRING;

/**
 * Reads and types an include-family site's argument list through the installed Latte adapter.
 */
final class ArgTyper
{

	private LatteVersionAdapterAccessor $adapterAccessor;

	private ?TemplateClassProperties $classes;

	private ?Parser $parser = null;

	/** @var array<string, true> */
	private array $classesRead = [];

	public function __construct(LatteVersionAdapterAccessor $adapterAccessor, ?TemplateClassProperties $classes = null)
	{
		$this->adapterAccessor = $adapterAccessor;
		$this->classes = $classes;
	}

	/**
	 * The classes whose declared method returns typed the site's unpacked and key expressions in this context.
	 *
	 * @return list<string>
	 */
	public function callClasses(IncludeTarget $site, TemplateContext $context): array
	{
		$this->classesRead = [];
		$this->typeArgs($site, $context);
		$classes = array_map('strval', array_keys($this->classesRead));
		$this->classesRead = [];
		sort($classes, SORT_STRING);

		return $classes;
	}

	/**
	 * What the arguments provide in Latte's order, a later item overriding an earlier one; what opens the set leaves
	 * the names written before it with an unknown type.
	 *
	 * @return array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null} `vars`: names every value has, with the union of its types; `maybe`: names only some have (type, why); `opener`: why a spread or an unproven key leaves the names open
	 */
	public function typeArgs(IncludeTarget $site, TemplateContext $context): array
	{
		$provided = $site->getProvided();
		if ($provided !== null) {
			return $provided;
		}

		$vars = [];
		$maybe = [];
		$opener = null;

		foreach ($this->parse($site) as $arg) {
			if ($arg->isSpread()) {
				$type = $arg->getVariable() !== null
					? $context->getVars()[$arg->getVariable()] ?? 'mixed'
					: $this->evaluated($arg->getSource(), $context, false) ?? 'mixed';
				$shapes = self::shapes($type);
				$unpacked = $arg->getVariable() !== null
					? '$' . $arg->getVariable()
					: (string) preg_replace('~^\s*(?:\.\.\.|\(expand\))\s*~', '', $arg->getSource());
				if ($shapes === null) {
					$opener ??= sprintf(
						'unpacks %s (%s), whose keys are not known',
						$unpacked,
						HandedTypeDescriptions::readable($type),
					);
					self::openUp($vars, $maybe);

					continue;
				}

				$keys = [];
				foreach ($shapes as $shape) {
					foreach ($shape as $key => $_) {
						$keys[$key] = true;
					}
				}

				foreach (array_keys($keys) as $key) {
					$types = [];
					$always = true;
					foreach ($shapes as $shape) {
						if (!isset($shape[$key])) {
							$always = false;

							continue;
						}

						$types[] = $shape[$key][0];
						$always = $always && !$shape[$key][1];
					}

					self::provide(
						$vars,
						$maybe,
						$key,
						DeclarationInjector::flatUnion($types),
						$always,
						sprintf(
							'unpacks %s (%s), which might not have the key \'%s\'',
							$unpacked,
							HandedTypeDescriptions::readable($type),
							$key,
						),
					);
				}
			} elseif ($arg->isDynamicKey()) {
				$keySource = (string) $arg->getKeySource();
				if (preg_match('~^\d+$~D', $keySource) === 1) {
					continue;
				}

				$keyType = $arg->getKeyVariable() !== null
					? $context->getVars()[$arg->getKeyVariable()] ?? 'mixed'
					: $this->evaluated($keySource, $context, true);
				$names = $keyType !== null ? self::constantStrings($keyType) : null;
				if ($names === null) {
					$opener ??= sprintf(
						'names a key by %s%s, whose value is not known',
						$keySource,
						$keyType !== null ? ' (' . $keyType . ')' : '',
					);
					self::openUp($vars, $maybe);

					continue;
				}

				foreach ($names as $name) {
					self::provide(
						$vars,
						$maybe,
						$name,
						$this->classifyExprType($arg, $context),
						count($names) === 1,
						sprintf('names a key by %s (%s), which might be another one', $keySource, $keyType),
					);
				}
			} elseif ($arg->getName() !== null) {
				$vars[$arg->getName()] = $this->classifyExprType($arg, $context);
				unset($maybe[$arg->getName()]);
			}
		}

		return ['vars' => $vars, 'maybe' => $maybe, 'open' => $opener !== null, 'opener' => $opener];
	}

	/**
	 * The variable the site hands on under the name (`control: $control`), null where it hands on another expression.
	 */
	public function variableNamed(IncludeTarget $site, string $name): ?string
	{
		if ($site->getProvided() !== null) {
			return null;
		}

		$variable = null;
		foreach ($this->parse($site) as $arg) {
			if ($arg->isSpread() || $arg->isDynamicKey()) {
				$variable = null;
			} elseif ($arg->getName() === $name) {
				$variable = $arg->getVariable();
			}
		}

		return $variable;
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, array{string, string}> $maybe
	 */
	private static function provide(
		array &$vars,
		array &$maybe,
		string $name,
		string $type,
		bool $always,
		string $reason
	): void
	{
		if ($always) {
			$vars[$name] = $type;
			unset($maybe[$name]);
		} elseif (isset($vars[$name])) {
			$vars[$name] = DeclarationInjector::flatUnion([$vars[$name], $type]);
		} elseif (isset($maybe[$name])) {
			$maybe[$name][0] = DeclarationInjector::flatUnion([$maybe[$name][0], $type]);
		} else {
			$maybe[$name] = [$type, $reason];
		}
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, array{string, string}> $maybe
	 */
	private static function openUp(array &$vars, array &$maybe): void
	{
		foreach ($vars as $name => $_) {
			$vars[$name] = 'mixed';
		}

		foreach ($maybe as $name => $_) {
			$maybe[$name][0] = 'mixed';
		}
	}

	/**
	 * @return list<array<string, array{string, bool}>>|null per shape of a sealed array shape or a union of them,
	 *   string key => [value type, optional]; null for any other type, an integer key or an unsealed shape
	 */
	private static function shapes(string $type): ?array
	{
		$node = PhpDocTypeQualifier::parse($type);
		$members = $node instanceof UnionTypeNode ? $node->types : [$node];
		$shapes = [];
		foreach ($members as $member) {
			if (!$member instanceof ArrayShapeNode || !$member->sealed) {
				return null;
			}

			$shape = [];
			foreach ($member->items as $item) {
				if ($item->keyName instanceof IdentifierTypeNode) {
					$key = $item->keyName->name;
				} elseif ($item->keyName instanceof ConstExprStringNode) {
					$key = $item->keyName->value;
				} else {
					return null;
				}

				// A decimal integer string is an integer key in a PHP array.
				if ((string) (int) $key === $key) {
					return null;
				}

				$shape[$key] = [(string) $item->valueType, $item->optional];
			}

			$shapes[] = $shape;
		}

		return $shapes;
	}

	/**
	 * @return list<string>|null
	 */
	private static function constantStrings(string $type): ?array
	{
		$node = PhpDocTypeQualifier::parse($type);
		$members = $node instanceof UnionTypeNode ? $node->types : [$node];
		$values = [];
		foreach ($members as $member) {
			if (!$member instanceof ConstTypeNode || !$member->constExpr instanceof ConstExprStringNode) {
				return null;
			}

			$values[$member->constExpr->value] = true;
		}

		return array_map('strval', array_keys($values));
	}

	/**
	 * Whether the site has a positional argument, which binds a block param by position and which `typeArgs()` does
	 * not see.
	 */
	public function hasPositionalArgs(IncludeTarget $site): bool
	{
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && !$arg->isDynamicKey() && $arg->getName() === null) {
				return true;
			}

			if (
				$arg->isSpread()
				&& $arg->getVariable() === null
				&& self::hasListItem($this->parsed($arg->getSource()))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a literal array has an item without a key or with an integer key, which binds a block param by position.
	 */
	private static function hasListItem(?Expr $expr): bool
	{
		if (!$expr instanceof Array_) {
			return false;
		}

		foreach ($expr->items as $item) {
			if (!$item->unpack && ($item->key === null || $item->key instanceof Int_)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Every non-spread argument's expression source in call order, a `name:`/`name =>` prefix stripped, as block
	 * params bind by declaration order.
	 *
	 * @return list<string>
	 */
	public function argSources(IncludeTarget $site): array
	{
		$sources = [];
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && !$arg->isDynamicKey()) {
				$sources[] = $arg->getSource();
			}
		}

		return $sources;
	}

	/**
	 * @return list<array{string, string}>
	 */
	public function namedArgSources(IncludeTarget $site): array
	{
		$pairs = [];
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && $arg->getName() !== null) {
				$pairs[] = [$arg->getName(), $arg->getSource()];
			}
		}

		return $pairs;
	}

	/**
	 * @return list<TagArgument>
	 */
	private function parse(IncludeTarget $site): array
	{
		return $this->adapterAccessor->get()->parseTagArguments($site->getArgsSource());
	}

	/**
	 * The type of an unpacked or key expression as PHP evaluates it at the site, when it reads nothing but literals,
	 * the context's variables and declared method returns.
	 *
	 * @return string|null null for an expression not read, which opens the set
	 */
	private function evaluated(string $source, TemplateContext $context, bool $key): ?string
	{
		$expr = $this->parsed($source);
		if ($expr === null) {
			return null;
		}

		return $key
			? $this->keyType($expr, $context->getVars())
			: $this->arrayType($expr, $context->getVars());
	}

	private function parsed(string $source): ?Expr
	{
		$this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
		$errors = new Collecting();
		$stmts = $this->parser->parse(
			'<?php ' . preg_replace('~^\s*(?:\.\.\.|\(expand\))~', '', $source) . ';',
			$errors,
		);

		return $errors->hasErrors() || $stmts === null || count($stmts) !== 1 || !$stmts[0] instanceof Expression
			? null
			: $stmts[0]->expr;
	}

	/**
	 * @param array<string, string> $vars
	 */
	private function keyType(Expr $expr, array $vars): ?string
	{
		if ($expr instanceof String_) {
			return self::quoted($expr->value);
		}

		return $this->evaluatedThrough($expr, $vars, fn (Expr $inner): ?string => $this->keyType($inner, $vars));
	}

	/**
	 * @param array<string, string> $vars
	 */
	private function arrayType(Expr $expr, array $vars): ?string
	{
		if (!$expr instanceof Array_) {
			return $this->evaluatedThrough(
				$expr,
				$vars,
				fn (Expr $inner): ?string => $this->arrayType($inner, $vars),
			);
		}

		$items = [];
		foreach ($expr->items as $item) {
			if (!$item->unpack && !$item->byRef && ($item->key === null || $item->key instanceof Int_)) {
				continue;
			}

			if ($item->unpack || $item->byRef || !$item->key instanceof String_) {
				return null;
			}

			$quoted = self::quoted($item->key->value);
			if ($quoted === null) {
				return null;
			}

			$items[$quoted] = $quoted . ': ' . self::valueType($item->value, $vars);
		}

		return 'array{' . implode(', ', $items) . '}';
	}

	/**
	 * @param array<string, string> $vars
	 * @param callable(Expr): (string|null) $evaluate
	 */
	private function evaluatedThrough(Expr $expr, array $vars, callable $evaluate): ?string
	{
		if ($expr instanceof Variable) {
			return is_string($expr->name) ? $vars[$expr->name] ?? null : null;
		}

		if ($expr instanceof MethodCall || $expr instanceof StaticCall) {
			return $this->callReturn($expr, $vars);
		}

		if ($expr instanceof FuncCall || $expr instanceof Plus) {
			return $this->classes !== null ? $this->classes->builtinCallType($expr, $vars) : null;
		}

		if ($expr instanceof Assign) {
			return $expr->var instanceof Variable ? $evaluate($expr->expr) : null;
		}

		if ($expr instanceof Ternary) {
			$if = $evaluate($expr->if ?? $expr->cond);
			$else = $evaluate($expr->else);

			return $if !== null && $else !== null ? DeclarationInjector::flatUnion([$if, $else]) : null;
		}

		return null;
	}

	/**
	 * The declared return of a public method of a variable of one class type, or of a static method of a named class.
	 *
	 * @param array<string, string> $vars
	 * @param MethodCall|StaticCall $call
	 */
	private function callReturn(Expr $call, array $vars): ?string
	{
		if ($this->classes === null || !$call->name instanceof Identifier) {
			return null;
		}

		if ($call instanceof MethodCall) {
			$class = $call->var instanceof Variable && is_string($call->var->name)
				? self::className($vars[$call->var->name] ?? null)
				: null;
		} else {
			$class = $call->class instanceof Name && !$call->class->isSpecialClassName()
				? $call->class->toString()
				: null;
		}

		if ($class === null) {
			return null;
		}

		$return = $this->classes->methodReturn($class, $call->name->toString(), $call instanceof StaticCall);
		if ($return === null) {
			return null;
		}

		foreach ($return['classes'] as $read) {
			$this->classesRead[$read] = true;
		}

		return $return['type'];
	}

	private static function className(?string $type): ?string
	{
		$node = $type !== null ? PhpDocTypeQualifier::parse($type) : null;

		return $node instanceof IdentifierTypeNode ? $node->name : null;
	}

	/**
	 * Types a value as a written argument: a literal by its value, a variable by the context.
	 *
	 * @param array<string, string> $vars
	 */
	private static function valueType(Expr $expr, array $vars): string
	{
		if ($expr instanceof String_) {
			return TagArgument::stringType($expr->value);
		}

		if ($expr instanceof Int_) {
			return (string) $expr->value;
		}

		if ($expr instanceof Float_) {
			return TagArgument::LITERAL_FLOAT;
		}

		if ($expr instanceof ConstFetch) {
			$name = strtolower($expr->name->toString());

			return $name === 'null' || $name === 'true' || $name === 'false' ? $name : 'mixed';
		}

		if ($expr instanceof Variable) {
			return is_string($expr->name) ? $vars[$expr->name] ?? 'mixed' : 'mixed';
		}

		if ($expr instanceof Assign) {
			return self::valueType($expr->expr, $vars);
		}

		return 'mixed';
	}

	/**
	 * @return string|null the key as a type string spells it, null for one with a quote or a backslash
	 */
	private static function quoted(string $value): ?string
	{
		return strpbrk($value, "'\\") === false ? "'" . $value . "'" : null;
	}

	private function classifyExprType(TagArgument $arg, TemplateContext $context): string
	{
		if ($arg->getVariable() !== null) {
			return $context->getVars()[$arg->getVariable()] ?? 'mixed';
		}

		return $arg->getLiteralType() ?? 'mixed';
	}

}
