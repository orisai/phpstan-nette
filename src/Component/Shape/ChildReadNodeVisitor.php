<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as CoalesceAssign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeVisitorAbstract;
use function get_class;

/**
 * Marks the child reads: those an existence check makes, those inside a try, those another read may ask for, and what
 * is done with each. One visitor for all of them, as each visitor is called for every node of every parsed file.
 */
final class ChildReadNodeVisitor extends NodeVisitorAbstract
{

	private const CHECKS = 1;

	private const FOLLOW_UPS = 2;

	private const TRIES = 4;

	private const ASKED = 8;

	/** Which marks a node is read for, by its class. */
	private const MARKS = [
		ArrayDimFetch::class => self::FOLLOW_UPS | self::ASKED,
		MethodCall::class => self::CHECKS | self::FOLLOW_UPS | self::ASKED,
		NullsafeMethodCall::class => self::CHECKS | self::FOLLOW_UPS,
		PropertyFetch::class => self::FOLLOW_UPS,
		NullsafePropertyFetch::class => self::FOLLOW_UPS,
		StaticCall::class => self::ASKED,
		Assign::class => self::CHECKS,
		AssignRef::class => self::CHECKS,
		CoalesceAssign::class => self::CHECKS,
		Coalesce::class => self::CHECKS,
		Isset_::class => self::CHECKS,
		Empty_::class => self::CHECKS,
		TryCatch::class => self::TRIES,
		ClassMethod::class => self::ASKED,
		Function_::class => self::ASKED,
	];

	private ExistenceCheckMarkingNodeVisitor $checks;

	private ReadFollowUpNodeVisitor $followUps;

	private CaughtReadNodeVisitor $tries;

	private AskedReadNodeVisitor $asked;

	public function __construct()
	{
		$this->checks = new ExistenceCheckMarkingNodeVisitor();
		$this->followUps = new ReadFollowUpNodeVisitor();
		$this->tries = new CaughtReadNodeVisitor();
		$this->asked = new AskedReadNodeVisitor();
	}

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function beforeTraverse(array $nodes)
	{
		return $this->asked->beforeTraverse($nodes);
	}

	public function enterNode(Node $node): ?Node
	{
		$marks = self::MARKS[get_class($node)] ?? 0;
		if ($marks === 0) {
			return null;
		}

		if (($marks & self::CHECKS) !== 0) {
			$this->checks->enterNode($node);
		}

		if (($marks & self::FOLLOW_UPS) !== 0) {
			$this->followUps->enterNode($node);
		}

		if (($marks & self::ASKED) !== 0) {
			$this->asked->enterNode($node);
		}

		if (($marks & self::TRIES) !== 0) {
			$this->tries->enterNode($node);
		}

		return null;
	}

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function afterTraverse(array $nodes)
	{
		return $this->asked->afterTraverse($nodes);
	}

}
