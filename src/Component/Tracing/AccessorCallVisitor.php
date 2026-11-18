<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function count;

// Names the function-like holding each parent accessor call, the body the rule traces it in.
final class AccessorCallVisitor extends NodeVisitorAbstract
{

	public const AttributeName = 'oriNetteAccessorCallBody';

	/** @var list<FunctionLike> */
	private array $bodies = [];

	public function beforeTraverse(array $nodes): ?array
	{
		$this->bodies = [];

		return null;
	}

	public function enterNode(Node $node): ?Node
	{
		if ($node instanceof FunctionLike) {
			$this->bodies[] = $node;

			return null;
		}

		if (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& $this->bodies !== []
			&& isset(ParentAccessors::methodNames()[$node->name->toString()])
		) {
			$node->setAttribute(self::AttributeName, $this->bodies[count($this->bodies) - 1]);
		}

		return null;
	}

	public function leaveNode(Node $node): ?Node
	{
		if ($node instanceof FunctionLike) {
			array_pop($this->bodies);
		}

		return null;
	}

}
