<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function sprintf;

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class TemplateComponentExistenceRule implements MultipleNodeTypesRule
{

	private const MAX_RENDERERS = 3;

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private TemplateRenderers $renderers;

	private ChildExistence $existence;

	private bool $enabled;

	private string $file = '';

	/** @var array<string, true> */
	private array $reported = [];

	public function __construct(ConfigurationGuard $guard, TemplateRenderers $renderers, ChildExistence $existence)
	{
		$guard->validate();
		$this->renderers = $renderers;
		$this->existence = $existence;
		$this->enabled = $guard->isComponentEnabled() && $guard->isLatteEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function getNodeTypes(): array
	{
		return [ArrayDimFetch::class, MethodCall::class, StaticCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !TemplatePath::is($scope->getFile())
			|| $node->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true
		) {
			return [];
		}

		$read = RendererRead::of($node, $scope);
		if ($read === null) {
			return [];
		}

		if ($read->getThrow() !== null && !$scope->getType($read->getThrow())->isTrue()->yes()) {
			return [];
		}

		if (
			$node instanceof ArrayDimFetch
			&& ($scope->isInExpressionAssign($node) || $scope->isUndefinedExpressionAllowed($node))
		) {
			return [];
		}

		$names = $scope->getType($read->getNameExpr())->getConstantStrings();
		if (count($names) !== 1) {
			return [];
		}

		// The guard is matched by the printed read, so a compiled `"x"` is spelled as the template's `'x'`.
		$name = $names[0]->getValue();
		$nameExpr = new String_($name);
		$receiver = $node instanceof StaticCall ? new Variable($read->getVariable()) : self::receiverOf($node);
		if (
			$receiver === null
			|| ExistenceGuard::guarded($receiver, $read->getNameExpr(), $scope)
			|| ExistenceGuard::guarded($receiver, $nameExpr, $scope)
			|| ($node instanceof StaticCall && $this->guardedOnPresenter($nameExpr, $scope))
		) {
			return [];
		}

		foreach (ComponentPath::split($name) as $segment) {
			if (!ComponentPath::isValidSegment($segment)) {
				return [];
			}
		}

		$classes = $this->renderers->classesOf($scope, $read->getVariable());
		$rendererType = $scope->getType(new Variable($read->getVariable()));
		if ($classes === [] || !$rendererType->isNull()->no()) {
			return [];
		}

		// Inside a form the Forms shape decides, as it does in PHP.
		$prefix = implode('-', $read->getPrefix());
		if (
			$prefix !== ''
			&& !(new ObjectType(self::FORMS_CONTAINER))->isSuperTypeOf(
				$scope->getType($receiver),
			)->no()
		) {
			return [];
		}

		$answers = [];
		foreach ($classes as $class) {
			if (!$rendererType->isSuperTypeOf(new ObjectType($class))->yes()) {
				return [];
			}

			if ($prefix !== '') {
				$outer = $this->existence->onClass($class, $prefix, false, $scope);
				if ($outer === null || $outer[0] !== Certainty::HAPPENS) {
					return [];
				}
			}

			$answer = $this->existence->onClass(
				$class,
				$prefix === '' ? $name : $prefix . '-' . $name,
				$this->existence->isOpen($class),
				$scope,
			);
			if ($answer === null) {
				return [];
			}

			$answers[$class] = $answer;
		}

		[$presence, $reasons] = ChildExistence::joined(array_values($answers));
		if ($presence === Certainty::HAPPENS) {
			return [];
		}

		// Each context of the template is a clone of its body. The renderers and their answers are the template's, not
		// the context's, so every context reaching this point answers the same: one read reports once.
		if ($scope->getFile() !== $this->file) {
			$this->file = $scope->getFile();
			$this->reported = [];
		}

		$line = $node->getStartLine() > 0 ? $node->getStartLine() : $read->getNameExpr()->getStartLine();
		$key = $line . "\0" . $read->getVariable() . "\0" . $name;
		if (isset($this->reported[$key])) {
			return [];
		}

		$this->reported[$key] = true;

		return [
			$this->error(
				$name,
				$scope->getType($receiver)->describe(VerbosityLevel::typeOnly()),
				$presence,
				$reasons,
				$answers,
				$read->getVariable(),
				$line,
			),
		];
	}

	/**
	 * @param Certainty::* $presence
	 * @param list<string> $reasons
	 * @param array<string, array{Certainty::*, list<string>}> $answers
	 */
	private function error(
		string $name,
		string $owner,
		string $presence,
		array $reasons,
		array $answers,
		string $variable,
		int $line
	): IdentifierRuleError
	{
		$missing = [];
		$paths = false;
		foreach ($answers as $class => [$answered]) {
			if ($answered !== Certainty::HAPPENS) {
				$missing[] = $class;
			}

			$paths = $paths || $answered === Certainty::MAYBE;
		}

		$several = count($answers) > 1;
		if ($presence === Certainty::NEVER && $reasons === []) {
			return RuleErrorBuilder::message(sprintf("Component '%s' does not exist on %s.", $name, $owner))
				->identifier('orisai.nette.component.noSuchComponent')
				->tip(
					'No renderer of the template holds it, and none declares its factory.'
						. ($several ? ' The template is rendered by ' . self::listed(array_keys($answers)) . '.' : ''),
				)
				->line($line)
				->build();
		}

		// The renderers lacking the child first, then what may add it to them.
		$why = [];
		if ($several && count($missing) < count($answers)) {
			$held = count($answers) - count($missing);
			$why[] = sprintf(
				'%d of the %d renderers of the template %s it; it is missing on %s.',
				$held,
				count($answers),
				$held === 1 ? 'holds' : 'hold',
				self::listed($missing),
			);
		} elseif ($several) {
			$why[] = sprintf(
				'None of the %d renderers of the template, %s, declares its factory.',
				count($answers),
				self::listed(array_keys($answers)),
			);
		}

		if ($reasons !== []) {
			$why[] = ($several ? 'Something else may add it there: ' : 'The container may hold children the analysis does not name: ')
				. implode('; ', $reasons) . '.';
		} elseif ($paths) {
			$why[] = 'It is added on some paths only.';
		}

		$why[] = sprintf("Check {ifset \$%s['%s']} before reading it.", $variable, $name);

		return RuleErrorBuilder::message(sprintf("Component '%s' may not exist on %s.", $name, $owner))
			->identifier('orisai.nette.component.possiblyNoSuchComponent')
			->tip(implode(' ', $why))
			->line($line)
			->build();
	}

	/**
	 * @param list<string> $classes
	 */
	private static function listed(array $classes): string
	{
		$shown = array_slice($classes, 0, self::MAX_RENDERERS);
		$more = count($classes) - count($shown);

		return implode(', ', $shown) . ($more > 0 ? sprintf(' and %d other%s', $more, $more === 1 ? '' : 's') : '');
	}

	// In a presenter's template `$control` is the presenter, so `{ifset $presenter['x']}` guards `{control x}` too.
	private function guardedOnPresenter(Expr $nameExpr, Scope $scope): bool
	{
		$presenters = $this->renderers->classesOf($scope, RendererRead::PRESENTER);

		return $presenters !== []
			&& $presenters === $this->renderers->classesOf($scope, RendererRead::CONTROL)
			&& ExistenceGuard::guarded(new Variable(RendererRead::PRESENTER), $nameExpr, $scope);
	}

	private static function receiverOf(Expr $read): ?Expr
	{
		return $read instanceof ArrayDimFetch || $read instanceof MethodCall ? $read->var : null;
	}

}
