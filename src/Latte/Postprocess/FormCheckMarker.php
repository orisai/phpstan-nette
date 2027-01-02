<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Support\ConditionTerm;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use function array_flip;
use function array_intersect_key;
use function array_pop;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function spl_object_id;

/**
 * Marks the reads of form components with the conditions they stand under, and the references of form tags also with
 * the components the template checks to exist.
 */
final class FormCheckMarker extends NodeVisitorAbstract
{

	/** Node attribute with the terms of the conditions around the node, a non-empty list of ConditionTerm. */
	public const CONDITIONS_ATTRIBUTE = 'latte.conditions';

	/**
	 * Node attribute with every component a condition of the template reads, a list of expressions: on every reference of
	 * a template with one, on every label of a template with a reference under a condition.
	 */
	public const CHECKS_ATTRIBUTE = 'latte.formChecks';

	/**
	 * Node attribute of the call of a `{form x}`: the variables holding the component it names, by the variable they
	 * read it from.
	 */
	public const HOLDERS_ATTRIBUTE = 'latte.formHolders';

	/** The Helpers methods the tags reading a component of a form compile to. */
	public const REFERENCES = ['formField', 'formFieldPart', 'formInput', 'formLabel', 'formContainer'];

	private const RECEIVERS = ['form', 'formContainer', 'control', 'presenter'];

	/** @var list<list<ConditionTerm>> */
	private array $conditions = [[]];

	/** @var array<int, list<ConditionTerm>> */
	private array $under = [];

	/** @var array<string, Expr> */
	private array $checks = [];

	/** @var list<StaticCall> */
	private array $references = [];

	/** @var list<array{Expr, non-empty-list<ConditionTerm>}> */
	private array $reads = [];

	/** @var array<string, int<1, max>> how often each variable is assigned */
	private array $written = [];

	/** @var array<string, array{string, string}> the receiver and the name of the component each variable is given */
	private array $held = [];

	/** @var list<array{StaticCall, string, array<string, array{string, string}>}> */
	private array $openings = [];

	/**
	 * @param array<Stmt> $stmts
	 * @param NodeVisitor $alongside another marker run by the same traversal
	 */
	public static function mark(array $stmts, NodeVisitor $alongside): void
	{
		$marker = new self();
		$traverser = new NodeTraverser();
		$traverser->addVisitor($marker);
		$traverser->addVisitor($alongside);
		$traverser->traverse($stmts);
		$marker->markReads();
		$marker->markChecks();
		$marker->markHolders();
	}

	/**
	 * @return null
	 */
	public function enterNode(Node $node)
	{
		if ($node instanceof ClassMethod) {
			$this->conditions = [[]];
		}

		$id = spl_object_id($node);
		if (isset($this->under[$id])) {
			$this->conditions[] = [...$this->conditions[count($this->conditions) - 1], ...$this->under[$id]];
		}

		if ($node instanceof If_) {
			$this->enterIf($node);
		} elseif ($node instanceof Ternary) {
			$this->check($node->cond);
			$this->under($node->if ?? $node->cond, $node->if === null ? [] : ConditionTerm::termsOf($node->cond));
			$this->under($node->else, ConditionTerm::termsOf($node->cond, true));
		} elseif ($node instanceof BooleanAnd) {
			$this->check($node->left);
			$this->under($node->right, ConditionTerm::termsOf($node->left));
		} elseif ($node instanceof Isset_) {
			foreach ($node->vars as $var) {
				$this->check($var);
			}
		} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			if (!self::isReference($node->expr, 'form', 'formObject', 'formContainer')) {
				$this->write($node->var);
				$this->hold($node);
			}
		} elseif ($node instanceof Foreach_) {
			$this->write($node->valueVar);
			if ($node->keyVar !== null) {
				$this->write($node->keyVar);
			}
		} elseif (
			$node instanceof ArrayDimFetch
			|| ($node instanceof MethodCall && $node->name instanceof Identifier)
		) {
			$this->keepConditions($node);
		} elseif ($node instanceof StaticCall && self::isReference($node, ...self::REFERENCES)) {
			$this->keepConditions($node);
			$this->references[] = $node;
		} elseif ($node instanceof StaticCall && $this->held !== [] && self::isReference($node, 'form')) {
			$name = $node->getArgs()[0]->value ?? null;
			if ($name instanceof String_) {
				$this->openings[] = [$node, $name->value, $this->held];
			}
		}

		return null;
	}

	/**
	 * @return null
	 */
	public function leaveNode(Node $node)
	{
		$id = spl_object_id($node);
		if (isset($this->under[$id])) {
			array_pop($this->conditions);
			unset($this->under[$id]);
		}

		return null;
	}

	private function enterIf(If_ $if): void
	{
		$before = [];
		$branches = [[$if->cond, $if->stmts, null]];
		foreach ($if->elseifs as $elseif) {
			$branches[] = [$elseif->cond, $elseif->stmts, $elseif];
		}

		foreach ($branches as [$cond, $stmts, $elseif]) {
			$this->check($cond);
			if ($elseif instanceof ElseIf_) {
				$this->under($cond, $before);
			}

			foreach ($stmts as $stmt) {
				$this->under($stmt, [...$before, ...ConditionTerm::termsOf($cond)]);
			}

			$before = [...$before, ...ConditionTerm::termsOf($cond, true)];
		}

		if ($if->else instanceof Else_) {
			$this->under($if->else, $before);
		}
	}

	/**
	 * @param list<ConditionTerm> $terms
	 */
	private function under(Node $node, array $terms): void
	{
		if ($terms !== []) {
			$this->under[spl_object_id($node)] = $terms;
		}
	}

	private function keepConditions(Expr $node): void
	{
		$conditions = $this->conditions[count($this->conditions) - 1];
		if ($conditions !== []) {
			$this->reads[] = [$node, $conditions];
		}
	}

	/**
	 * Marks each read with its conditions but those on a variable the template writes.
	 */
	private function markReads(): void
	{
		foreach ($this->reads as [$node, $conditions]) {
			$kept = [];
			foreach ($conditions as $term) {
				if (array_intersect_key($this->written, array_flip($term->variables())) === []) {
					$kept[] = $term;
				}
			}

			if ($kept !== []) {
				$node->setAttribute(self::CONDITIONS_ATTRIBUTE, $kept);
			}
		}
	}

	private function write(Expr $target): void
	{
		foreach (WrittenVariables::of($target) as $variable) {
			$this->written[$variable] = ($this->written[$variable] ?? 0) + 1;
		}
	}

	/**
	 * Keeps the component a variable is given.
	 *
	 * @param Assign|AssignRef|AssignOp $assignment
	 */
	private function hold(Expr $assignment): void
	{
		$read = $assignment->expr;
		if (
			!$assignment instanceof Assign
			|| !$assignment->var instanceof Variable
			|| !is_string($assignment->var->name)
			|| (!$read instanceof ArrayDimFetch && !$read instanceof MethodCall)
			|| !$read->var instanceof Variable
			|| ($read instanceof MethodCall && $read->isPartialFunctionApplication())
		) {
			return;
		}

		$receiver = self::receiverOf($read);
		$name = $read instanceof ArrayDimFetch ? $read->dim : $read->getArgs()[0]->value ?? null;
		if ($receiver !== null && $name instanceof String_) {
			$this->held[$assignment->var->name] = [$receiver, $name->value];
		}
	}

	/**
	 * Marks each `{form x}` with the variables given its component before, by their only assignment.
	 */
	private function markHolders(): void
	{
		foreach ($this->openings as [$opening, $form, $held]) {
			$holders = [];
			foreach ($held as $variable => [$receiver, $name]) {
				if ($name === $form && $this->written[$variable] === 1 && !isset($this->written[$receiver])) {
					$holders[$receiver][] = $variable;
				}
			}

			if ($holders !== []) {
				$opening->setAttribute(self::HOLDERS_ATTRIBUTE, $holders);
			}
		}
	}

	/**
	 * Keeps the components read in the condition.
	 */
	private function check(Node $condition): void
	{
		if ($condition instanceof ArrayDimFetch || $condition instanceof MethodCall) {
			$receiver = self::receiverOf($condition);
			if ($receiver !== null) {
				$this->checks[$receiver . ' ' . spl_object_id($condition)] = $condition;

				return;
			}
		}

		foreach ($condition->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $condition->$name;
			foreach (is_array($sub) ? $sub : [$sub] as $inner) {
				if ($inner instanceof Node) {
					$this->check($inner);
				}
			}
		}
	}

	/**
	 * The variable a chain of component reads starts at.
	 */
	private static function receiverOf(Expr $read): ?string
	{
		$reads = 0;
		while (true) {
			if ($read instanceof ArrayDimFetch && $read->dim !== null) {
				$read = $read->var;
			} elseif (
				$read instanceof MethodCall
				&& $read->name instanceof Identifier
				&& $read->name->toString() === 'getComponent'
				&& !$read->isPartialFunctionApplication()
				&& isset($read->getArgs()[0])
			) {
				$read = $read->var;
			} else {
				break;
			}

			$reads++;
		}

		return $reads > 0
			&& $read instanceof Variable
			&& is_string($read->name)
			&& in_array($read->name, self::RECEIVERS, true)
				? $read->name
				: null;
	}

	private function markChecks(): void
	{
		$checks = [];
		foreach ($this->checks as $check) {
			$receiver = self::receiverOf($check);
			// Whether `$form` is the form of the tag is read off the template, where a write before its {form} is seen.
			if ($receiver === 'form' || !isset($this->written[(string) $receiver])) {
				$checks[] = $check;
			}
		}

		$conditions = false;
		foreach ($this->references as $reference) {
			$conditions = $conditions || $reference->hasAttribute(self::CONDITIONS_ATTRIBUTE);
		}

		foreach ($checks !== [] || $conditions ? $this->references : [] as $reference) {
			if ($checks !== [] || $reference->getAttribute(FormTagMarker::TAG_ATTRIBUTE) === FormTagMarker::LABEL) {
				$reference->setAttribute(self::CHECKS_ATTRIBUTE, $checks);
			}
		}
	}

	private static function isReference(Expr $expr, string ...$methods): bool
	{
		return $expr instanceof StaticCall
			&& $expr->class instanceof Name
			&& $expr->class->toString() === Helpers::class
			&& $expr->name instanceof Identifier
			&& in_array($expr->name->toString(), $methods, true);
	}

}
