<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\DependencyInjection\Container;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use Throwable;
use function array_change_key_case;
use function array_key_exists;
use function array_unique;
use function array_values;
use function count;
use function is_string;
use function serialize;

/**
 * The strings PHPStan knows a PHP expression of a template to give, its variables of the types the template declares.
 */
final class TargetExpressions
{

	private const MAX_STRINGS = 64;

	private Container $container;

	private ?CustomsHarvester $harvester;

	private ?Parser $parser = null;

	/** @var array<string, list<string>|null> */
	private array $strings = [];

	public function __construct(Container $container, ?CustomsHarvester $harvester = null)
	{
		$this->container = $container;
		$this->harvester = $harvester;
	}

	/**
	 * @param array<string, string> $types by the variable
	 * @return list<string>|null null where the expression may give any other value
	 */
	public function strings(string $php, array $types): ?array
	{
		$key = $php . "\0" . serialize($types);
		if (!array_key_exists($key, $this->strings)) {
			$this->strings[$key] = $this->evaluated($php, $types);
		}

		return $this->strings[$key];
	}

	/**
	 * @param array<string, string> $types
	 * @return list<string>|null
	 */
	private function evaluated(string $php, array $types): ?array
	{
		$expression = $this->parsed($php);
		if ($expression === null || $this->callsLatteFunction($expression)) {
			return null;
		}

		try {
			$found = $this->container->getByType(ScopeFactory::class)
				->create(ScopeContext::create('template.latte'))
				->getType($this->typed($expression, $types))
				->getConstantStrings();
		} catch (Throwable $e) {
			return null;
		}

		$strings = [];
		foreach ($found as $string) {
			$strings[] = $string->getValue();
		}

		$strings = array_values(array_unique($strings));

		return $strings === [] || count($strings) > self::MAX_STRINGS ? null : $strings;
	}

	private function parsed(string $php): ?Expr
	{
		$this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();
		try {
			$statement = ($this->parser->parse('<?php ' . $php . ';') ?? [])[0] ?? null;
		} catch (Error $e) {
			return null;
		}

		return $statement instanceof Expression ? $statement->expr : null;
	}

	/**
	 * Whether the expression calls a function registered in Latte, which shadows the PHP one of the name.
	 */
	private function callsLatteFunction(Expr $expression): bool
	{
		$functions = $this->harvester === null ? [] : array_change_key_case(
			$this->harvester->harvest()->getFunctions(),
		);
		foreach ((new NodeFinder())->findInstanceOf([$expression], FuncCall::class) as $call) {
			if ($call->name instanceof Name && isset($functions[$call->name->toLowerString()])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, string> $types
	 */
	private function typed(Expr $expression, array $types): Expr
	{
		$resolver = $this->container->getByType(TypeStringResolver::class);
		$resolved = [];
		foreach ((new NodeFinder())->findInstanceOf([$expression], Variable::class) as $variable) {
			if (is_string($variable->name) && isset($types[$variable->name])) {
				$resolved[$variable->name] = $resolver->resolve($types[$variable->name]);
			}
		}

		$traverser = new NodeTraverser(new class ($resolved) extends NodeVisitorAbstract {

			/** @var array<string, Type> */
			private array $types;

			/**
			 * @param array<string, Type> $types
			 */
			public function __construct(array $types)
			{
				$this->types = $types;
			}

			public function leaveNode(Node $node): ?Node
			{
				return $node instanceof Variable
					? new TypeExpr(
						is_string($node->name) ? $this->types[$node->name] ?? new MixedType() : new MixedType(),
					)
					: null;
			}

		});
		$typed = $traverser->traverse([$expression])[0] ?? null;

		return $typed instanceof Expr ? $typed : $expression;
	}

}
