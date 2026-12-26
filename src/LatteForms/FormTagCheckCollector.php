<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Postprocess\FormCheckMarker;
use OriPhpstan\Nette\Latte\Postprocess\FormTagMarker;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Type\ObjectType;
use function count;
use function is_array;
use function is_string;
use function ltrim;

/**
 * Collects per form tag of a template that checks components or has a tag under a condition: the components proven to
 * exist where the tag stands, by the variable they are read from, and the terms of the conditions around it.
 *
 * @phpstan-type FormTag array{string, int, bool, string, list<array{string, list<string>}>, list<array{string, string}>}
 *
 * @implements Collector<StaticCall, FormTag>
 */
final class FormTagCheckCollector implements Collector
{

	public const FORM = 'form';

	public const CONTAINER = 'formContainer';

	public const RENDERER = 'control';

	private const PRESENTER = 'presenter';

	private LatteUniverse $universe;

	private ExprPrinter $printer;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, LatteUniverse $universe, ExprPrinter $printer)
	{
		$this->universe = $universe;
		$this->printer = $printer;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	/**
	 * @param StaticCall $node
	 * @return FormTag|null template, line, whether the tag is a label, name pattern, proven paths, and each term normalised and as written
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		$checks = $node->getAttribute(FormCheckMarker::CHECKS_ATTRIBUTE);
		$conditions = $node->getAttribute(FormCheckMarker::CONDITIONS_ATTRIBUTE);
		$name = $node->args[0] ?? null;
		if (
			(!is_array($checks) && !is_array($conditions))
			|| !$this->enabled
			|| !$node->class instanceof Name
			|| ltrim($node->class->toString(), '\\') !== Helpers::class
			|| !$name instanceof Arg
		) {
			return null;
		}

		$pattern = FormMacroNameCollector::patternOf($name->value);
		if ($pattern === null) {
			return null;
		}

		$proven = [];
		foreach (is_array($checks) ? $checks : [] as $check) {
			$path = $check instanceof Expr && self::isProven($check, $scope)
				? $this->pathOf($check, FormMacroNameCollector::valuesIn($name->value), $scope)
				: null;
			if ($path !== null) {
				$proven[] = $path;
			}
		}

		$terms = [];
		foreach (is_array($conditions) ? $conditions : [] as $term) {
			if ($term instanceof ConditionTerm) {
				$terms[] = [$term->normalised(), $term->asWritten()];
			}
		}

		$line = $node->getStartLine();

		return [
			$this->universe->relativePath($scope->getFile()),
			$line > 0 ? $line : $name->value->getStartLine(),
			$node->getAttribute(FormTagMarker::TAG_ATTRIBUTE) === FormTagMarker::LABEL,
			$pattern,
			$proven,
			$terms,
		];
	}

	private static function isProven(Expr $check, Scope $scope): bool
	{
		if ($check instanceof ArrayDimFetch && $check->dim !== null) {
			return ExistenceGuard::guarded($check->var, $check->dim, $scope);
		}

		return $check instanceof MethodCall
			&& ($check->args[0] ?? null) instanceof Arg
			&& ExistenceGuard::guarded($check->var, $check->args[0]->value, $scope);
	}

	/**
	 * The variable the component is read from and the path from it, a value the name of the tag is written with as
	 * DYNAMIC_SEGMENT; null for a path with another value in it.
	 *
	 * @param list<Expr> $values
	 * @return array{string, list<string>}|null
	 */
	private function pathOf(Expr $check, array $values, Scope $scope): ?array
	{
		$path = [];
		while ($check instanceof ArrayDimFetch || $check instanceof MethodCall) {
			$dim = $check instanceof ArrayDimFetch ? $check->dim : $check->getArgs()[0]->value ?? null;
			if ($dim === null) {
				return null; // @codeCoverageIgnore the marker keeps reads of a name only
			}

			$names = ComponentPath::offsetNames($scope->getType($dim));
			if (count($names) === 1) {
				$path = [...ComponentPath::split($names[0]), ...$path];
			} elseif (
				count($values) === 1
				&& $this->printer->printExpr($values[0]) === $this->printer->printExpr($dim)
			) {
				$path = [ComponentNameSyntax::DYNAMIC_SEGMENT, ...$path];
			} else {
				return null;
			}

			$check = $check->var;
		}

		if (!$check instanceof Variable || !is_string($check->name)) {
			return null; // @codeCoverageIgnore the marker keeps reads from a variable only
		}

		if ($check->name !== self::PRESENTER) {
			return [$check->name, $path];
		}

		return (new ObjectType(Presenter::class))->isSuperTypeOf($scope->getType(new Variable(self::RENDERER)))->yes()
			? [self::RENDERER, $path]
			: null;
	}

}
