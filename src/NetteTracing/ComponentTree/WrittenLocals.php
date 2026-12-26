<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use PhpParser\Node;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use function in_array;
use function is_string;

/**
 * The variables a body may change after they are bound.
 */
final class WrittenLocals
{

	private const ATTRIBUTE = 'oriNetteWrittenLocals';

	/** @var array<Node> */
	private array $body;

	/** @var array<string, true> */
	private array $names = [];

	private bool $unknown = false;

	/**
	 * @param array<Node> $body
	 */
	private function __construct(array $body)
	{
		$this->body = $body;
		(new NodeFinder())->find($body, function (Node $node): bool {
			$this->read($node);

			return false;
		});
	}

	public static function of(FunctionLike $node): self
	{
		$body = $node instanceof ArrowFunction ? [$node->expr] : $node->getStmts() ?? [];
		$known = $node->getAttribute(self::ATTRIBUTE);
		if ($known instanceof self && $known->body === $body) {
			return $known;
		}

		$written = new self($body);
		$node->setAttribute(self::ATTRIBUTE, $written);

		return $written;
	}

	/**
	 * Whether the body may change the variable.
	 */
	public function mayWrite(string $name): bool
	{
		return $this->unknown || isset($this->names[$name]);
	}

	private function read(Node $node): void
	{
		if ($node instanceof Variable) {
			$this->unknown = $this->unknown || !is_string($node->name);
		} elseif ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp) {
			$this->write($node->var);
		} elseif ($node instanceof Unset_) {
			foreach ($node->vars as $var) {
				$this->write($var);
			}
		} elseif ($node instanceof Foreach_) {
			$this->write($node->valueVar);
			if ($node->keyVar !== null) {
				$this->write($node->keyVar);
			}
		} elseif ($node instanceof ClosureUse) {
			if ($node->byRef) {
				$this->write($node->var);
			}
		} elseif (
			$node instanceof Static_
			|| $node instanceof Global_
			|| ($node instanceof FuncCall
				&& $node->name instanceof Name
				&& in_array($node->name->toLowerString(), ['extract', 'parse_str'], true))
		) {
			$this->unknown = true;
		}
	}

	private function write(Expr $target): void
	{
		if ($target instanceof Variable) {
			if (is_string($target->name)) {
				$this->names[$target->name] = true;
			}
		} elseif ($target instanceof List_ || $target instanceof Array_) {
			foreach ($target->items as $item) {
				if ($item !== null) {
					$this->write($item->value);
				}
			}
		}
	}

}
