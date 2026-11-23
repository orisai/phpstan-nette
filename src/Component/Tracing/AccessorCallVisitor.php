<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Support\MagicProperties;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function count;

// Names the function-like holding each parent accessor call, each read of a magic property whose getter is one and each
// read of a child, the body the rules trace it in.
final class AccessorCallVisitor extends NodeVisitorAbstract
{

	public const AttributeName = 'oriNetteAccessorCallBody';

	/** @var array<string, true>|null */
	private static ?array $methodNames = null;

	/** @var array<string, true>|null */
	private static ?array $propertyNames = null;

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

		if ($this->bodies === []) {
			return null;
		}

		if (
			(
				($node instanceof MethodCall || $node instanceof PropertyFetch)
				&& $node->name instanceof Identifier
				&& isset(($node instanceof MethodCall ? self::methodNames() : self::propertyNames())[$node->name->toString()])
			)
			|| ($node instanceof ArrayDimFetch && $node->dim !== null)
		) {
			$node->setAttribute(self::AttributeName, $this->bodies[count($this->bodies) - 1]);
		}

		return null;
	}

	/**
	 * @return array<string, true>
	 */
	private static function methodNames(): array
	{
		return self::$methodNames ??= ParentAccessors::methodNames() + ['getComponent' => true, 'offsetGet' => true, 'offsetExists' => true];
	}

	/**
	 * @return array<string, true>
	 */
	private static function propertyNames(): array
	{
		return self::$propertyNames ??= MagicProperties::readingOneOf(ParentAccessors::methodNames());
	}

	public function leaveNode(Node $node): ?Node
	{
		if ($node instanceof FunctionLike) {
			array_pop($this->bodies);
		}

		return null;
	}

}
