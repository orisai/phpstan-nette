<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use function in_array;
use function is_string;

/**
 * Marks each control reference with the tag it is compiled from, read from what is called on the control.
 */
final class FormTagMarker extends NodeVisitorAbstract
{

	/** Node attribute carrying the name of the tag, `name` for `n:name`. */
	public const TAG_ATTRIBUTE = 'latte.formTag';

	public const N_NAME = 'name';

	public const LABEL = 'label';

	private const REFERENCES = ['formField', 'formFieldPart', 'formInput', 'formLabel'];

	/** What only `n:name` calls, on the element the control or its label gives. */
	private const ELEMENT_CALLS = ['attributes', 'getHtml'];

	private const CONTROL_CALLS = [
		'getControl' => 'input',
		'getControlPart' => 'input',
		'getLabel' => self::LABEL,
		'getLabelPart' => self::LABEL,
		'getError' => 'inputError',
	];

	/** @var array<string, StaticCall> variable => the reference it holds */
	private array $held = [];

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
		if ($node instanceof Assign) {
			$this->hold($node);
		} elseif ($node instanceof MethodCall) {
			$this->markReceiver($node);
		} elseif ($node instanceof StaticCall && self::isReference($node, 'formLabel')) {
			$this->markReference($node, self::LABEL);
		} elseif ($node instanceof StaticCall && self::isReference($node, 'formInput')) {
			$this->markReference($node, 'input');
		}

		return null;
	}

	/** Only the outermost value of `$latteInput = $_input = Helpers::formField()` names the reference. */
	private function hold(Assign $assign): void
	{
		$value = $assign->expr;
		while ($value instanceof Assign) {
			$value = $value->expr;
		}

		if ($assign->var instanceof Variable && is_string($assign->var->name) && $value instanceof StaticCall) {
			$this->held[$assign->var->name] = $value;
		}
	}

	private function markReceiver(MethodCall $call): void
	{
		$tag = null;
		$receiver = $call;
		while ($receiver instanceof MethodCall || $receiver instanceof Assign) {
			if ($receiver instanceof Assign) {
				$receiver = $receiver->expr;

				continue;
			}

			$method = $receiver->name instanceof Identifier ? $receiver->name->toString() : '';
			$tag ??= in_array($method, self::ELEMENT_CALLS, true)
				? self::N_NAME
				: (self::CONTROL_CALLS[$method] ?? null);
			$receiver = $receiver->var;
		}

		if ($tag !== null) {
			$this->markReference($receiver, $tag);
		}
	}

	/** The outermost call is met first, so the first mark is the right one. */
	private function markReference(Expr $reference, string $tag): void
	{
		if ($reference instanceof Variable && is_string($reference->name)) {
			$reference = $this->held[$reference->name] ?? null;
		}

		if (!$reference instanceof StaticCall || !self::isReference($reference, ...self::REFERENCES)) {
			return;
		}

		if (!$reference->hasAttribute(self::TAG_ATTRIBUTE)) {
			$reference->setAttribute(self::TAG_ATTRIBUTE, $tag);
		}

		$name = $reference->args[0] ?? null;
		if ($name instanceof Arg && $name->value instanceof Variable) {
			$this->markReference($name->value, $tag);
		}
	}

	private static function isReference(StaticCall $call, string ...$methods): bool
	{
		return $call->class instanceof Name
			&& $call->class->toString() === Helpers::class
			&& $call->name instanceof Identifier
			&& in_array($call->name->toString(), $methods, true);
	}

}
