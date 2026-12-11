<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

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

// Reads an include-family site's argument list through the installed adapter, so no consumer
// tokenizes Latte syntax itself.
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

	// The classes whose declared method returns typed the site's unpacked and key expressions in this context: what the
	// provided names depend on besides the templates.

	/**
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

	// What the arguments provide in Latte's order (a later item overrides an earlier one, as in the PHP array the tag
	// compiles to): a name every value of the arguments has (with the union of its types), a name only some have
	// (`maybe`, why) and whether a spread or a key the type does not prove leaves the names open (`opener`, why). A
	// spread proves its names when its type is a sealed array shape, or a union of them, with string keys; a key
	// expression when its type is a constant string. What opens the set leaves the names written before it with an
	// unknown type.

	/**
	 * @return array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null}
	 */
	public function typeArgs(IncludeTarget $site, TemplateContext $context): array
	{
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
					$opener ??= sprintf('unpacks %s (%s), whose keys are not known', $unpacked, $type);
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
						sprintf('unpacks %s (%s), which might not have the key \'%s\'', $unpacked, $type, $key),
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

	// The members of a sealed array shape, or of a union of them, by string key: value type and whether the key is
	// optional; null for any other type, an integer key (a positional argument) or an unsealed shape.

	/**
	 * @return list<array<string, array{string, bool}>>|null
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

	// Block params bind POSITIONALLY at the call site (BlockDispatchEliminator's own direct-call
	// rewrite matches by position), but typeArgs() above only recognizes `name: expr`/`name =>
	// expr` pairs - a bare positional argument is invisible to it. Consumers checking a block's
	// own declared params against what an edge provides must know when this gap could hide a
	// real binding, rather than silently trusting an unrelated same-named ambient value.
	public function hasPositionalArgs(IncludeTarget $site): bool
	{
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && !$arg->isDynamicKey() && $arg->getName() === null) {
				return true;
			}
		}

		return false;
	}

	// Every non-spread argument's expression source in call order, a `name:`/`name =>` prefix
	// stripped: block params thread by declaration order, so a name a caller writes never picks
	// the target param.

	/**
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

	// The type of an unpacked or key expression as PHP evaluates it at the site, when it reads nothing but literals and
	// the context's variables: an array literal whose keys are constant strings is a sealed shape (its values typed as
	// written arguments are), a string literal that constant string, an assignment its value, a ternary the union of
	// its results; null for anything else (a call, a constant, a property, an integer key), which opens the set.
	private function evaluated(string $source, TemplateContext $context, bool $key): ?string
	{
		$this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
		$errors = new Collecting();
		$stmts = $this->parser->parse(
			'<?php ' . preg_replace('~^\s*(?:\.\.\.|\(expand\))~', '', $source) . ';',
			$errors,
		);
		if ($errors->hasErrors() || $stmts === null || count($stmts) !== 1 || !$stmts[0] instanceof Expression) {
			return null;
		}

		return $key
			? $this->keyType($stmts[0]->expr, $context->getVars())
			: $this->arrayType($stmts[0]->expr, $context->getVars());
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

	// A call evaluates once, where PHP evaluates the argument array; only its declared return is read, never what the
	// call does: a public method of a variable of one class type, or a static method of a named class.

	/**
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

	// A value is typed as a written argument's: a literal by its kind, a variable by the context.

	/**
	 * @param array<string, string> $vars
	 */
	private static function valueType(Expr $expr, array $vars): string
	{
		if ($expr instanceof String_) {
			return TagArgument::LITERAL_STRING;
		}

		if ($expr instanceof Int_) {
			return TagArgument::LITERAL_INT;
		}

		if ($expr instanceof Float_) {
			return TagArgument::LITERAL_FLOAT;
		}

		if ($expr instanceof ConstFetch) {
			$name = strtolower($expr->name->toString());

			return $name === 'null'
				? TagArgument::LITERAL_NULL
				: ($name === 'true' || $name === 'false' ? TagArgument::LITERAL_BOOL : 'mixed');
		}

		if ($expr instanceof Variable) {
			return is_string($expr->name) ? $vars[$expr->name] ?? 'mixed' : 'mixed';
		}

		if ($expr instanceof Assign) {
			return self::valueType($expr->expr, $vars);
		}

		return 'mixed';
	}

	// A key the type string spells as written; one with a quote or a backslash is not read.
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
