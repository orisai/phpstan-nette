<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Access\JudgedReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\AskedReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\CaughtReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use OriPhpstan\Nette\Component\Tracing\AccessorCallVisitor;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce as CoalesceAssign;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\PropertyHook;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitorAbstract;
use function get_class;

/**
 * Sets every mark the component rules read, handing a node to the marks of its class. One visitor for all of them, as
 * each visitor is called for every node of every parsed file.
 */
final class ComponentNodeVisitor extends NodeVisitorAbstract
{

	private const CHECKS = 1;

	private const FOLLOW_UPS = 2;

	private const TRIES = 4;

	private const ASKED = 8;

	private const ACCESSORS = 16;

	private const ADDED = 32;

	private const NULL_COMPARED = 64;

	private const STATEMENTS = 128;

	private const BODIES = 256;

	private const JUDGED = 512;

	/** Which marks a node is read for, by its class. */
	private const MARKS = [
		ArrayDimFetch::class => self::FOLLOW_UPS | self::ASKED,
		MethodCall::class => self::CHECKS | self::FOLLOW_UPS | self::ASKED | self::ACCESSORS | self::ADDED | self::JUDGED,
		NullsafeMethodCall::class => self::CHECKS | self::FOLLOW_UPS | self::ADDED | self::JUDGED,
		PropertyFetch::class => self::FOLLOW_UPS | self::ACCESSORS,
		NullsafePropertyFetch::class => self::FOLLOW_UPS,
		StaticCall::class => self::ASKED | self::ADDED | self::JUDGED,
		FuncCall::class => self::ADDED | self::JUDGED,
		Assign::class => self::CHECKS | self::ADDED | self::JUDGED,
		AssignRef::class => self::CHECKS,
		CoalesceAssign::class => self::CHECKS,
		Coalesce::class => self::CHECKS,
		Isset_::class => self::CHECKS,
		Empty_::class => self::CHECKS,
		Identical::class => self::NULL_COMPARED,
		NotIdentical::class => self::NULL_COMPARED,
		Expression::class => self::STATEMENTS,
		New_::class => self::JUDGED,
		Unset_::class => self::JUDGED,
		TryCatch::class => self::TRIES,
		ClassMethod::class => self::ASKED | self::BODIES,
		Function_::class => self::ASKED | self::BODIES,
		Closure::class => self::BODIES,
		ArrowFunction::class => self::BODIES,
		PropertyHook::class => self::BODIES,
	];

	private ExistenceCheckMarkingNodeVisitor $checks;

	private ReadFollowUpNodeVisitor $followUps;

	private CaughtReadNodeVisitor $tries;

	private AskedReadNodeVisitor $asked;

	private AccessorCallVisitor $accessors;

	private DirectFactoryCallVisitor $added;

	private NullComparisonParentVisitor $nullCompared;

	private StatementExpressionVisitor $statements;

	private JudgedReadNodeVisitor $judged;

	public function __construct()
	{
		$this->checks = new ExistenceCheckMarkingNodeVisitor();
		$this->followUps = new ReadFollowUpNodeVisitor();
		$this->tries = new CaughtReadNodeVisitor();
		$this->asked = new AskedReadNodeVisitor();
		$this->accessors = new AccessorCallVisitor();
		$this->added = new DirectFactoryCallVisitor();
		$this->nullCompared = new NullComparisonParentVisitor();
		$this->statements = new StatementExpressionVisitor();
		$this->judged = new JudgedReadNodeVisitor();
	}

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function beforeTraverse(array $nodes)
	{
		$this->accessors->beforeTraverse($nodes);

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

		if (($marks & (self::ACCESSORS | self::BODIES)) !== 0) {
			$this->accessors->enterNode($node);
		}

		if (($marks & self::ADDED) !== 0) {
			$this->added->enterNode($node);
		}

		if (($marks & self::NULL_COMPARED) !== 0) {
			$this->nullCompared->enterNode($node);
		}

		if (($marks & self::STATEMENTS) !== 0) {
			$this->statements->enterNode($node);
		}

		if (($marks & self::JUDGED) !== 0) {
			$this->judged->enterNode($node);
		}

		return null;
	}

	public function leaveNode(Node $node): ?Node
	{
		return ((self::MARKS[get_class($node)] ?? 0) & self::BODIES) !== 0
			? $this->accessors->leaveNode($node)
			: null;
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
