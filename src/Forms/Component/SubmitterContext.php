<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ScopedSubmitter;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use function end;
use function in_array;
use function is_string;
use function max;

/**
 * Which scoped buttons (ValidationScopes) can have submitted the form where its values are read, and so which
 * controls may be missing there.
 */
final class SubmitterContext
{

	private const NO = 0;

	private const MAYBE = 1;

	private const EXACT = 2;

	/** @var bool typing a narrowing condition may read the values again */
	private static bool $resolving = false;

	private ContainerModel $model;

	public function __construct(ContainerModel $model)
	{
		$this->model = $model;
	}

	public function shapeAt(FormShape $shape, Expr $at, Scope $scope): FormShape
	{
		$submitters = self::submitters($shape);
		if ($submitters === []) {
			return $shape;
		}

		$this->model->getResolutions()->ask(static fn (): string => self::class);
		if (self::$resolving) {
			return self::select($shape, []);
		}

		self::$resolving = true;
		$this->model->getResolutions()->enter(static fn (): string => self::class);
		try {
			return self::select($shape, $this->reach($shape, $submitters, $at, $scope));
		} finally {
			self::$resolving = false;
			$this->model->getResolutions()->leave();
		}
	}

	/**
	 * @return array<string, ScopedSubmitter>
	 */
	public static function submitters(FormShape $shape): array
	{
		$submitters = [];
		foreach ($shape->getSlots() as $slot) {
			$submitters += $slot->getScopedOutBy();
		}

		foreach ($shape->getContainers() as $child) {
			$submitters += self::submitters($child);
		}

		return $submitters;
	}

	/**
	 * Whether each scoped button of the shape reaches a read at $at.
	 *
	 * @return array<string, bool> the buttons that may (false) or certainly (true) have submitted the form there, empty when none does
	 */
	public function reachingAt(FormShape $shape, Expr $at, Scope $scope): array
	{
		$submitters = self::submitters($shape);
		if ($submitters === []) {
			return [];
		}

		$this->model->getResolutions()->ask(static fn (): string => self::class);
		if (self::$resolving) {
			return [];
		}

		self::$resolving = true;
		$this->model->getResolutions()->enter(static fn (): string => self::class);
		try {
			$reaching = [];
			foreach ($this->reach($shape, $submitters, $at, $scope) as $key => $value) {
				if ($value !== self::NO) {
					$reaching[$key] = $value === self::EXACT && $submitters[$key]->isScopeKnown();
				}
			}

			return $reaching;
		} finally {
			self::$resolving = false;
			$this->model->getResolutions()->leave();
		}
	}

	/**
	 * @param array<string, ScopedSubmitter> $submitters
	 * @return array<string, int>
	 */
	private function reach(FormShape $shape, array $submitters, Expr $at, Scope $scope): array
	{
		$contexts = $this->model->handlerContextsAt($at, $scope);
		$reach = [];
		foreach ($submitters as $key => $submitter) {
			if ($contexts === null) {
				$reach[$key] = self::MAYBE;

				continue;
			}

			$best = self::NO;
			foreach ($contexts as [$event, $receiver]) {
				$best = max($best, self::eventReach($event, $receiver, $submitter, $submitters, $shape));
			}

			$reach[$key] = $best;
		}

		$function = $this->model->enclosingFunctionAt($at, $scope);
		if ($function === null) {
			return $reach;
		}

		foreach (self::submittedByFacts($function, $at, $scope) as [$button, $isSubmitter]) {
			$matched = self::identify($button, $submitters);
			if ($matched === null) {
				if ($isSubmitter && self::isButtonOf($button, $shape)) {
					foreach ($reach as $key => $value) {
						$reach[$key] = self::NO;
					}
				}

				continue;
			}

			foreach ($reach as $key => $value) {
				if ($key === $matched->getKey()) {
					$reach[$key] = $isSubmitter ? ($value === self::NO ? self::NO : self::EXACT) : self::NO;
				} elseif ($isSubmitter) {
					$reach[$key] = self::NO;
				}
			}
		}

		foreach ((new NodeFinder())->findInstanceOf(self::body($function), MethodCall::class) as $call) {
			if (
				!$call->name instanceof Identifier
				|| $call->name->toLowerString() !== 'issubmitted'
				|| $call->isPartialFunctionApplication()
				|| $call->getArgs() !== []
			) {
				continue;
			}

			$submitted = $scope->getScopeType($call);
			foreach ($submitters as $key => $submitter) {
				if ($submitted->isSuperTypeOf(new ObjectType($submitter->getButtonClass()))->no()) {
					$reach[$key] = self::NO;
				}
			}
		}

		return $reach;
	}

	/**
	 * @param array<string, ScopedSubmitter> $submitters
	 */
	private static function eventReach(
		string $event,
		Expr $receiver,
		ScopedSubmitter $submitter,
		array $submitters,
		FormShape $shape
	): int
	{
		if ($event === 'onSuccess') {
			return $submitter->reachesOnSuccess() ? self::MAYBE : self::NO;
		}

		if ($event === 'onClick' || $event === 'onInvalidClick') {
			$matched = self::identify($receiver, $submitters);
			if ($matched !== null) {
				return $matched->getKey() === $submitter->getKey() ? self::EXACT : self::NO;
			}

			return self::isButtonOf($receiver, $shape) ? self::NO : self::MAYBE;
		}

		return self::MAYBE;
	}

	/**
	 * @param array<string, ScopedSubmitter> $submitters
	 */
	private static function identify(Expr $button, array $submitters): ?ScopedSubmitter
	{
		$name = self::buttonName($button);
		foreach ($submitters as $submitter) {
			if ($name !== null) {
				if ($submitter->getName() === $name) {
					return $submitter;
				}
			} elseif (
				$button instanceof Variable
				&& is_string($button->name)
				&& in_array($button->name, $submitter->getVariables(), true)
			) {
				return $submitter;
			}
		}

		return null;
	}

	/**
	 * The name of a button spelled `$form['save']` or `$form->addSubmit('save')...`.
	 */
	private static function buttonName(Expr $button): ?string
	{
		while ($button instanceof MethodCall) {
			$first = $button->getRawArgs()[0] ?? null;
			if (
				$button->name instanceof Identifier
				&& in_array(
					$button->name->toLowerString(),
					['addsubmit', 'addbutton', 'addimagebutton', 'addimage'],
					true,
				)
			) {
				return $first instanceof Node\Arg && $first->value instanceof String_ ? $first->value->value : null;
			}

			$button = $button->var;
		}

		return $button instanceof ArrayDimFetch ? ComponentPath::offsetName($button->dim) : null;
	}

	/**
	 * Whether the button is named in the shape: an unscoped one, when no scoped button matched.
	 */
	private static function isButtonOf(Expr $button, FormShape $shape): bool
	{
		$name = self::buttonName($button);

		return $name !== null
			&& isset($shape->getComponentTypes()[$name])
			&& !isset($shape->getSlots()[$name]);
	}

	/**
	 * The buttons a condition around $at proves to be, or not to be, the submitter: `$button->isSubmittedBy()` as
	 * PHPStan remembers it at $at, and `$form->isSubmitted() === $button` guarding $at.
	 *
	 * @return list<array{Expr, bool}>
	 */
	private static function submittedByFacts(FunctionLike $function, Expr $at, Scope $scope): array
	{
		$facts = [];
		$finder = new NodeFinder();
		foreach ($finder->findInstanceOf(self::body($function), MethodCall::class) as $call) {
			if (
				!$call->name instanceof Identifier
				|| $call->name->toLowerString() !== 'issubmittedby'
				|| $call->isPartialFunctionApplication()
				|| $call->getArgs() !== []
			) {
				continue;
			}

			// The node is of another parse of the file: a rule's scope would type it anew, without the remembered condition.
			$type = $scope->getScopeType($call);
			if ($type->isTrue()->yes()) {
				$facts[] = [$call->var, true];
			} elseif ($type->isFalse()->yes()) {
				$facts[] = [$call->var, false];
			}
		}

		foreach ($finder->findInstanceOf(self::body($function), If_::class) as $if) {
			$comparison = self::submitterComparison($if->cond);
			if ($comparison === null) {
				continue;
			}

			[$button, $equal] = $comparison;
			if (self::contains($if->stmts, $at)) {
				$facts[] = [$button, $equal];
			} elseif (
				(self::contains($if->elseifs, $at) || ($if->else !== null && self::contains([$if->else], $at)))
				|| ($at->getStartFilePos() > $if->getEndFilePos() && $if->elseifs === [] && $if->else === null && self::leaves(
					$if->stmts,
				))
			) {
				$facts[] = [$button, !$equal];
			}
		}

		return $facts;
	}

	/**
	 * @return array{Expr, bool}|null
	 */
	private static function submitterComparison(Expr $cond): ?array
	{
		if ($cond instanceof BooleanNot) {
			$inner = self::submitterComparison($cond->expr);

			return $inner === null ? null : [$inner[0], !$inner[1]];
		}

		if (!$cond instanceof Identical && !$cond instanceof NotIdentical) {
			return null;
		}

		$button = self::isSubmittedCall($cond->left)
			? $cond->right
			: (self::isSubmittedCall($cond->right) ? $cond->left : null);

		return $button === null ? null : [$button, $cond instanceof Identical];
	}

	private static function isSubmittedCall(Expr $expr): bool
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toLowerString() === 'issubmitted'
			&& !$expr->isPartialFunctionApplication()
			&& $expr->getArgs() === [];
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private static function leaves(array $stmts): bool
	{
		$last = end($stmts);

		return $last instanceof Return_
			|| ($last instanceof Expression && ($last->expr instanceof Throw_ || $last->expr instanceof Exit_));
	}

	/**
	 * @param array<Node> $nodes
	 */
	private static function contains(array $nodes, Expr $at): bool
	{
		foreach ($nodes as $node) {
			if ($at->getStartFilePos() >= $node->getStartFilePos() && $at->getEndFilePos() <= $node->getEndFilePos()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array<Node>
	 */
	private static function body(FunctionLike $function): array
	{
		return $function->getStmts() ?? [];
	}

	/**
	 * @param array<string, int> $reach
	 */
	private static function select(FormShape $shape, array $reach): FormShape
	{
		$slots = $shape->getSlots();
		foreach ($slots as $name => $slot) {
			$best = self::NO;
			$exactKnown = false;
			foreach ($slot->getScopedOutBy() as $key => $submitter) {
				$value = $reach[$key] ?? self::MAYBE;
				$best = max($best, $value);
				$exactKnown = $exactKnown || ($value === self::EXACT && $submitter->isScopeKnown());
			}

			if ($best === self::EXACT && $exactKnown) {
				$slots[$name] = $slot->withOmitted()->withBeforeScopes($slot);
			} elseif ($best !== self::NO) {
				$slots[$name] = $slot->withOmissionMaybe()->withBeforeScopes($slot);
			}
		}

		$containers = $shape->getContainers();
		foreach ($containers as $name => $child) {
			$containers[$name] = self::select($child, $reach);
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

}
