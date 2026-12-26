<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\TagReads;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\FormScopes;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function array_slice;
use function in_array;
use function is_array;

/**
 * Marks the compiled call of each tag reading a component with the expressions that are the container it reads from.
 *
 * @phpstan-import-type OpenScope from FormScopes
 */
final class TagReadMarker extends NodeVisitorAbstract
{

	private const FIELDS = ['formField', 'formFieldPart', 'formInput', 'formLabel', self::CONTAINER];

	private const CONTAINER = 'formContainer';

	private const FORMS = [self::FORM, self::FORM_OBJECT];

	private const FORM = 'form';

	private const FORM_OBJECT = 'formObject';

	private const COMPONENT = 'component';

	private const FORM_VARIABLE = 'form';

	private const RENDERER_VARIABLE = 'control';

	/** The container around the tags outside a form, which no variable of the template is known to be. */
	private const OUTSIDE_VARIABLE = "\0outside";

	/** @var list<array{StaticCall, string}> */
	private array $tags = [];

	/** @var array<string, true> variables the scopes do not follow the value of */
	private array $written = [];

	private bool $removes = false;

	private int $loops = 0;

	/**
	 * @param array<Stmt> $stmts
	 */
	public static function mark(array $stmts): void
	{
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new self());
		$traverser->traverse($stmts);
	}

	/**
	 * @return null
	 */
	public function enterNode(Node $node)
	{
		if ($node instanceof ClassMethod) {
			$this->tags = [];
			$this->written = [];
			$this->removes = false;
			$this->loops = 0;
		}

		if (self::isLoop($node)) {
			$this->loops++;
		}

		$tag = $node instanceof StaticCall ? self::tagOf($node) : null;
		if ($node instanceof StaticCall && $tag !== null) {
			$this->tags[] = [$node, $tag];
		} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			$opened = $node->expr instanceof StaticCall ? self::tagOf($node->expr) : null;
			if (!in_array($opened, [...self::FORMS, self::CONTAINER], true)) {
				$this->write($node->var);
			}
		} elseif ($node instanceof Foreach_) {
			$this->write($node->valueVar);
			if ($node->keyVar !== null) {
				$this->write($node->keyVar);
			}
		} elseif ($node instanceof Unset_ || ($node instanceof CallLike && self::mayRemove($node))) {
			$this->removes = true;
		}

		return null;
	}

	/**
	 * @return null
	 */
	public function leaveNode(Node $node)
	{
		if (self::isLoop($node)) {
			$this->loops--;
		}

		if ($node instanceof ClassMethod) {
			foreach ($this->tags as [$call, $tag]) {
				$this->markTag($call, $tag);
			}
		}

		return null;
	}

	private function markTag(StaticCall $call, string $tag): void
	{
		$receivers = in_array($tag, self::FIELDS, true) ? $this->ofScope($call) : $this->ofRenderer($call, $tag);
		$binds = in_array($tag, self::FORMS, true) ? self::FORM_VARIABLE : null;
		if ($receivers === [] && $binds === null) {
			return;
		}

		// PHPStan forgets a removed component of the one expression it is removed by.
		$call->setAttribute(
			TagReads::ATTRIBUTE,
			new TagReads(
				$receivers,
				$this->removes ? array_slice($receivers, 0, 1) : $receivers,
				$binds,
				$tag !== self::COMPONENT,
			),
		);
	}

	private static function isLoop(Node $node): bool
	{
		return $node instanceof Foreach_
			|| $node instanceof For_
			|| $node instanceof While_
			|| $node instanceof Do_;
	}

	private static function tagOf(StaticCall $call): ?string
	{
		$name = $call->class instanceof Name
			&& $call->class->toString() === Helpers::class
			&& $call->name instanceof Identifier
				? $call->name->toString()
				: null;

		return in_array($name, [...self::FIELDS, ...self::FORMS, self::COMPONENT], true) ? $name : null;
	}

	/** Keeps a written variable, but `$form` outside a loop, whose value the scopes follow in the order of the code. */
	private function write(Expr $target): void
	{
		foreach (WrittenVariables::of($target) as $variable) {
			if ($this->loops > 0 || $variable !== self::FORM_VARIABLE) {
				$this->written[$variable] = true;
			}
		}
	}

	/**
	 * @return list<Expr>
	 */
	private function ofRenderer(StaticCall $call, string $tag): array
	{
		return $tag === self::FORM_OBJECT
			|| $call->hasAttribute(Helpers::FORM_SCOPE_ATTRIBUTE)
			|| isset($this->written[self::RENDERER_VARIABLE])
				? []
				: [new Variable(self::RENDERER_VARIABLE)];
	}

	/**
	 * @return list<Expr>
	 */
	private function ofScope(StaticCall $call): array
	{
		$scope = $call->getAttribute(FormScopes::ATTRIBUTE);
		if (!is_array($scope)) {
			return [];
		}

		/** @var OpenScope $scope */
		$forms = [];
		if ($scope['form'] && !$scope['method']->hasNestedForm() && !isset($this->written[self::FORM_VARIABLE])) {
			$forms[] = new Variable(self::FORM_VARIABLE);
		}

		if ($scope['name'] !== null && !isset($this->written[self::RENDERER_VARIABLE])) {
			$forms[] = self::below(new Variable(self::RENDERER_VARIABLE), $scope['name']);
		}

		if ($scope['outside'] && !$this->removes) {
			$forms[] = new Variable(self::OUTSIDE_VARIABLE);
		}

		$receivers = [];
		foreach ($forms as $form) {
			foreach ($scope['containers'] as $container) {
				$form = self::below($form, $container);
			}

			$receivers[] = $form;
		}

		return $receivers;
	}

	/**
	 * The read of the component as code spells it: PHPStan knows an expression by its spelling.
	 */
	private static function below(Expr $receiver, Expr $name): Expr
	{
		if (!$name instanceof String_) {
			return new ArrayDimFetch($receiver, $name);
		}

		foreach (ComponentPath::split($name->value) as $segment) {
			$receiver = new ArrayDimFetch($receiver, new String_($segment));
		}

		return $receiver;
	}

	/** Whether the call may take a component off a form of the template. */
	private static function mayRemove(CallLike $call): bool
	{
		if (
			$call instanceof MethodCall
			&& $call->name instanceof Identifier
			&& $call->name->toLowerString() === 'removecomponent'
		) {
			return true;
		}

		if (
			$call instanceof StaticCall
			&& $call->class instanceof Name
			&& $call->class->toString() === Helpers::class
		) {
			return false;
		}

		foreach ($call->getRawArgs() as $arg) {
			if (
				$arg instanceof Arg
				&& $arg->value instanceof Variable
				&& in_array($arg->value->name, [self::FORM_VARIABLE, self::CONTAINER], true)
			) {
				return true;
			}
		}

		return false;
	}

}
