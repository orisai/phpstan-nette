<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Forms\Rule\ReadConditions;
use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\RendererExpressions;
use OriPhpstan\Nette\Latte\Postprocess\FormCheckMarker;
use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\Printer\ExprPrinter;
use function array_map;
use function implode;
use function is_array;
use function sprintf;

/**
 * Template conditions that read the same as the condition a renderer's code adds a form component under: the two are
 * evaluated apart, so the one in the template proves nothing of the component.
 */
final class LookAlikeConditions implements ReadConditions
{

	private RendererExpressions $expressions;

	private LatteUniverse $universe;

	private ExprPrinter $printer;

	public function __construct(RendererExpressions $expressions, LatteUniverse $universe, ExprPrinter $printer)
	{
		$this->expressions = $expressions;
		$this->universe = $universe;
		$this->printer = $printer;
	}

	public function lookAlike(Expr $read, Scope $scope, ShapeOrigin $origin, string $name): ?string
	{
		$terms = $read->getAttribute(FormCheckMarker::CONDITIONS_ATTRIBUTE);
		if (!is_array($terms)) {
			return null;
		}

		$conditions = [];
		foreach ($terms as $term) {
			if ($term instanceof ConditionTerm) {
				$conditions[$term->normalised()] = $term->asWritten();
			}
		}

		return $this->tip(
			$this->universe->relativePath($scope->getFile()),
			$conditions,
			$origin,
			$name,
			'it',
			$this->checkOf($read),
			$scope instanceof DependencyTracker ? $scope : null,
		);
	}

	/**
	 * @param array<string, string> $conditions normalised term => as written, of the conditions around the tag or read
	 * @param string $place what the conditions are around, as the tip names it
	 * @param DependencyTracker|null $scope what depends on the renderers, null where everything runs again
	 */
	public function tip(
		string $template,
		array $conditions,
		ShapeOrigin $origin,
		string $name,
		string $place,
		?string $check,
		?DependencyTracker $scope = null
	): ?string
	{
		if ($conditions === []) {
			return null;
		}

		$written = null;
		foreach ($origin->addsOf($name) as [$method, $terms]) {
			if ($terms === []) {
				continue;
			}

			$written ??= $this->inRenderer($template, $conditions, $scope);
			$same = [];
			foreach (array_map([RendererExpressions::class, 'canonical'], $terms) as $term) {
				if (!isset($written[$term])) {
					continue 2;
				}

				$same[] = $written[$term];
			}

			return sprintf(
				"The condition `%s` around %s reads the same as the one that adds '%s' in %s, but it is evaluated"
				. ' again and may give another result.%s',
				implode(' && ', $same),
				$place,
				$name,
				$method,
				$check === null ? '' : ' Check the control instead: ' . $check . '.',
			);
		}

		return null;
	}

	/**
	 * @param array<string, string> $conditions
	 * @return array<string, string> the term in the renderer's code => as the template writes it
	 */
	private function inRenderer(string $template, array $conditions, ?DependencyTracker $scope): array
	{
		$written = [];
		foreach ($conditions as $term => $asWritten) {
			$inRenderer = $this->expressions->inRenderer($template, $term, $scope);
			if ($inRenderer !== null) {
				$written[$inRenderer] = $asWritten;
			}
		}

		return $written;
	}

	private function checkOf(Expr $read): ?string
	{
		if ($read instanceof ArrayDimFetch) {
			return sprintf('{ifset %s}', $this->printer->printExpr($read));
		}

		if (!$read instanceof MethodCall || !($read->args[0] ?? null) instanceof Arg) {
			return null; // @codeCoverageIgnore a component is read by an offset or by getComponent()
		}

		return sprintf(
			'{if %s->getComponent(%s, false)}',
			$this->printer->printExpr($read->var),
			$this->printer->printExpr($read->args[0]->value),
		);
	}

}
