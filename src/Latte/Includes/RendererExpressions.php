<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use function array_keys;
use function assert;
use function count;
use function preg_match_all;
use function preg_replace;
use function str_replace;
use function strtr;

/**
 * The conditions of a template as its renderers write them: every template variable replaced by the code its value is
 * assigned from.
 */
final class RendererExpressions
{

	private const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	private const RENDERER = '$this';

	private const USER = '$this->user';

	private const GETTERS = ['->getUser()' => '->user', '->getPresenter()' => '->presenter'];

	private TemplateNeighbourhood $neighbourhood;

	private Container $container;

	private Parser $parser;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array<string, string|null>> template => variable => expression */
	private array $expressions = [];

	/** @var array<string, array<string, true>> template => the files of its renderers */
	private array $files = [];

	public function __construct(
		TemplateNeighbourhood $neighbourhood,
		Container $container,
		Parser $parser,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->neighbourhood = $neighbourhood;
		$this->container = $container;
		$this->parser = $parser;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * Two terms reading the same are equal so.
	 */
	public static function canonical(string $term): string
	{
		return strtr($term, self::GETTERS);
	}

	/**
	 * The term (ConditionTerm::normalised()) in the code of the renderers.
	 *
	 * @param DependencyTracker|null $scope what depends on the renderers, null where everything runs again
	 * @return string|null null where a variable of it is not assigned from one expression of `$this`
	 */
	public function inRenderer(string $template, string $term, ?DependencyTracker $scope): ?string
	{
		if (preg_match_all('~\$(\w+)~', $term, $matches) === 0) {
			return null;
		}

		$written = [];
		foreach ($matches[1] as $variable) {
			$expression = $this->of($template, $variable);
			if ($expression === null) {
				$written = null;

				break;
			}

			$written['$' . $variable] = $expression;
		}

		if ($scope !== null) {
			foreach (array_keys($this->files[$template] ?? []) as $file) {
				$scope->trackFileDependency($file);
			}
		}

		if ($written === null) {
			return null;
		}

		foreach ($written as $variable => $expression) {
			$term = (string) preg_replace(
				'~' . str_replace('$', '\$', $variable) . '\b~',
				str_replace('$', "\0", $expression),
				$term,
			);
		}

		return self::canonical(str_replace("\0", '$', $term));
	}

	private function of(string $template, string $variable): ?string
	{
		if (!isset($this->expressions[$template])) {
			$this->expressions[$template] = [];
			$this->files[$template] = [];
		}

		return $this->expressions[$template][$variable] ??= $this->resolve($template, $variable);
	}

	private function resolve(string $template, string $variable): ?string
	{
		if ($variable === 'control') {
			return self::RENDERER;
		}

		$classes = [];
		foreach ($this->neighbourhood->renderingRecordsReaching($template) as $record) {
			$classes[$record['class']] = true;
		}

		if ($variable === 'presenter') {
			$presenters = 0;
			foreach ($classes as $class => $_) {
				$presenters += (int) (
					$this->reflectionProvider->hasClass($class)
					&& $this->reflectionProvider->getClass($class)->is(Presenter::class)
				);
			}

			return $presenters === 0
				? self::RENDERER . '->presenter'
				: ($presenters === count($classes) ? self::RENDERER : null);
		}

		$source = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
		assert(
			$source instanceof DiscoveryRecordSource,
		); // @codeCoverageIgnore run in a spawned process only, its assertions off
		$expressions = [];
		foreach ($classes as $class => $_) {
			$assignment = $source->factsFor($class)->getAssignments()[$variable] ?? null;
			foreach ($assignment === null ? [] : $assignment->getSites() as $site) {
				$this->files[$template][$site['file']] = true;
				$expression = $this->assignedAt($site['file'], $site['line'], $variable);
				$expressions[$expression ?? ''] = true;
			}
		}

		if ($expressions === []) {
			return $variable === 'user' ? self::USER : null;
		}

		$expression = array_keys($expressions)[0];

		return count($expressions) === 1 && $expression !== '' ? $expression : null;
	}

	/**
	 * The one expression of `$this` a statement at the line assigns the variable of the template from.
	 */
	private function assignedAt(string $file, int $line, string $variable): ?string
	{
		$assigned = (new NodeFinder())->find(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node->getStartLine() <= $line
				&& $node->getEndLine() >= $line
				&& self::valueOf($node, $variable) !== null,
		);
		$value = count($assigned) === 1 ? self::valueOf($assigned[0], $variable) : null;
		if ($value === null || !self::isRead($value)) {
			return null;
		}

		return ConditionTerm::termsOf($value)[0]->normalised();
	}

	private static function valueOf(Node $node, string $variable): ?Expr
	{
		if ($node instanceof Assign) {
			return $node->var instanceof PropertyFetch
				&& $node->var->name instanceof Identifier
				&& $node->var->name->toString() === $variable
					? $node->expr
					: null;
		}

		if (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === 'add'
			&& ($node->args[0] ?? null) instanceof Arg
			&& ($node->args[1] ?? null) instanceof Arg
		) {
			return $node->args[0]->value instanceof String_ && $node->args[0]->value->value === $variable
				? $node->args[1]->value
				: null;
		}

		return $node instanceof ArrayItem && $node->key instanceof String_ && $node->key->value === $variable
			? $node->value
			: null;
	}

	/**
	 * Whether the expression only reads properties and calls methods, `$this` first.
	 */
	private static function isRead(Expr $expr): bool
	{
		while ($expr instanceof PropertyFetch || $expr instanceof MethodCall) {
			$expr = $expr->var;
		}

		return $expr instanceof Variable && $expr->name === 'this';
	}

}
