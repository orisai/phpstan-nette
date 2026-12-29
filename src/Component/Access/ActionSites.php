<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Unset_;
use function in_array;

/**
 * Reads what a node does with a component from its syntax alone.
 */
final class ActionSites
{

	public const NODES = [
		ArrayDimFetch::class,
		Assign::class,
		MethodCall::class,
		NullsafeMethodCall::class,
		NullsafePropertyFetch::class,
		PropertyFetch::class,
		Unset_::class,
	];

	private const READS = ['getcomponent', 'offsetget', 'offsetexists'];

	private function __construct()
	{
	}

	/**
	 * @return list<ActionSite>
	 */
	public static function of(Node $node): array
	{
		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			$site = self::ofCall($node);

			return $site === null ? [] : [$site];
		}

		if ($node instanceof Assign) {
			$site = self::ofWrite($node);

			return $site === null ? [] : [$site];
		}

		if ($node instanceof Unset_) {
			$sites = [];
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && $var->dim !== null) {
					$sites[] = new ActionSite(
						ActionSite::CHILD,
						Action::REMOVE,
						$var->var,
						'',
						true,
						$var->dim,
					);
				}
			}

			return $sites;
		}

		if ($node instanceof ArrayDimFetch) {
			return JudgedReadNodeVisitor::isJudged($node) ? [] : self::ofRead($node);
		}

		if (
			($node instanceof PropertyFetch || $node instanceof NullsafePropertyFetch)
			&& $node->name instanceof Identifier
			&& !JudgedReadNodeVisitor::isWritten($node)
		) {
			return [
				new ActionSite(
					ActionSite::PROPERTY,
					MemberActions::ofProperty($node->name->toString(), false),
					$node->var,
					$node->name->toString(),
				),
			];
		}

		return [];
	}

	/**
	 * @return list<ActionSite> the read of a child the expression is
	 */
	public static function ofRead(Expr $expr): array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null
				? []
				: [new ActionSite(ActionSite::CHILD, Action::READ, $expr->var, '', true, $expr->dim, null, $expr)];
		}

		if (
			(!$expr instanceof MethodCall && !$expr instanceof NullsafeMethodCall)
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
			|| !in_array($expr->name->toLowerString(), self::READS, true)
		) {
			return [];
		}

		$arguments = self::arguments($expr);

		return [
			new ActionSite(
				ActionSite::CHILD,
				Action::READ,
				$expr->var,
				'',
				true,
				$arguments[0] ?? $arguments['name'] ?? null,
				null,
				$expr,
			),
		];
	}

	/**
	 * The arguments of a call, each judged with the call and not on its own.
	 *
	 * @return array<int|string, Expr> by position or name
	 */
	public static function arguments(Expr\CallLike $call): array
	{
		if ($call->isPartialFunctionApplication()) {
			return [];
		}

		$arguments = [];
		foreach ($call->getArgs() as $position => $arg) {
			if ($arg->unpack) {
				break;
			}

			$arguments[$arg->name === null ? $position : $arg->name->toString()] = $arg->value;
		}

		return $arguments;
	}

	/**
	 * Whether the expression can only be a component if it reads one.
	 */
	public static function mayRead(Expr $expr): bool
	{
		return $expr instanceof Variable
			|| $expr instanceof ArrayDimFetch
			|| $expr instanceof MethodCall
			|| $expr instanceof NullsafeMethodCall
			|| $expr instanceof PropertyFetch
			|| $expr instanceof NullsafePropertyFetch
			|| $expr instanceof Assign
			|| $expr instanceof New_
			|| $expr instanceof Expr\StaticCall;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function ofCall(Expr $call): ?ActionSite
	{
		if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
			return null;
		}

		$member = $call->name->toString();
		$name = $call->name->toLowerString();
		$arguments = self::arguments($call);
		if (in_array($name, self::READS, true)) {
			return JudgedReadNodeVisitor::isJudged($call) ? null : self::ofRead($call)[0] ?? null;
		}

		if ($name === 'removecomponent' && isset($arguments[0])) {
			return new ActionSite(ActionSite::CHILD, Action::REMOVE, $arguments[0]);
		}

		$action = MemberActions::ofMethod($name);
		if ($action === Action::REMOVE) {
			return new ActionSite(ActionSite::CHILD, $action, $call->var, '', true, $arguments[0] ?? null);
		}

		if ($action !== Action::ADD) {
			return new ActionSite(ActionSite::METHOD, $action, $call->var, $member);
		}

		if ($name === 'addcomponent') {
			return new ActionSite(
				ActionSite::CHILD,
				$action,
				$call->var,
				$member,
				true,
				$arguments[1] ?? $arguments['name'] ?? null,
				$arguments[0] ?? $arguments['component'] ?? null,
			);
		}

		if ($name === 'offsetset') {
			return new ActionSite(
				ActionSite::CHILD,
				$action,
				$call->var,
				$member,
				true,
				$arguments[0] ?? null,
				$arguments[1] ?? null,
			);
		}

		return new ActionSite(
			ActionSite::CHILD,
			$action,
			$call->var,
			$member,
			true,
			$arguments[0] ?? $arguments['name'] ?? null,
			$call,
		);
	}

	private static function ofWrite(Assign $assign): ?ActionSite
	{
		$target = $assign->var;
		if ($target instanceof ArrayDimFetch) {
			$holder = $target->var;
			if ($holder instanceof PropertyFetch && $holder->name instanceof Identifier) {
				if (!MemberActions::isEvent($holder->name->toString())) {
					return null;
				}

				return new ActionSite(
					ActionSite::PROPERTY,
					Action::HANDLE,
					$holder->var,
					$holder->name->toString(),
				);
			}

			return new ActionSite(ActionSite::CHILD, Action::ADD, $holder, '', true, $target->dim, $assign->expr);
		}

		if (!$target instanceof PropertyFetch || !$target->name instanceof Identifier) {
			return null;
		}

		return new ActionSite(
			ActionSite::PROPERTY,
			MemberActions::ofProperty($target->name->toString(), true),
			$target->var,
			$target->name->toString(),
		);
	}

}
