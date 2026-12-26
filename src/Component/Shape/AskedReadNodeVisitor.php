<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitorAbstract;
use function count;

/**
 * Marks the reads of children by names another read of the same function may repeat, the tags of a template by those of
 * the whole template.
 */
final class AskedReadNodeVisitor extends NodeVisitorAbstract
{

	public const ATTRIBUTE = 'oriNetteReadAsked';

	/** @var list<array{Expr, list<string>|null}> the reads with the names in their name, null for one no literal */
	private array $reads = [];

	/** Where the outermost function around the reads ends in the file. */
	private int $functionEnd = -1;

	private bool $ofTemplate = false;

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function beforeTraverse(array $nodes)
	{
		$this->reads = [];
		$this->functionEnd = -1;
		$this->ofTemplate = false;

		return null;
	}

	public function enterNode(Node $node): ?Node
	{
		if ($node instanceof ArrayDimFetch || $node instanceof MethodCall) {
			$read = ChildRead::of($node);
			if ($read !== null) {
				$this->reads[] = [$node, self::namesIn($read[1])];
			}
		} elseif ($node instanceof StaticCall) {
			if ($node->getAttribute(TagReads::ATTRIBUTE) instanceof TagReads) {
				$this->ofTemplate = true;
				$name = $node->args[0] ?? null;
				if ($name instanceof Arg) {
					$this->reads[] = [$node, self::namesIn($name->value)];
				}
			}
		} elseif (
			($node instanceof ClassMethod || $node instanceof Function_)
			&& $node->getStartFilePos() > $this->functionEnd
		) {
			$this->functionEnd = $node->getEndFilePos();
			if (!$this->ofTemplate) {
				$this->markAsked();
			}
		}

		return null;
	}

	/**
	 * @param array<Node> $nodes
	 * @return null
	 */
	public function afterTraverse(array $nodes)
	{
		$this->markAsked();

		return null;
	}

	private function markAsked(): void
	{
		$readsOf = [];
		$computed = 0;
		foreach ($this->reads as [, $names]) {
			if ($names === null) {
				$computed++;

				continue;
			}

			foreach ($names as $name) {
				$readsOf[$name] = ($readsOf[$name] ?? 0) + 1;
			}
		}

		$any = $computed > 0 && count($this->reads) > 1;
		foreach ($this->reads as [$read, $names]) {
			$asked = $any;
			foreach ($asked ? [] : $names ?? [] as $name) {
				$asked = $asked || $readsOf[$name] > 1;
			}

			if ($asked) {
				$read->setAttribute(self::ATTRIBUTE, true);
			}
		}

		$this->reads = [];
	}

	/**
	 * @return list<string>|null
	 */
	private static function namesIn(Expr $name): ?array
	{
		if ($name instanceof String_ || $name instanceof Int_) {
			return ComponentPath::split((string) $name->value);
		}

		return null;
	}

}
