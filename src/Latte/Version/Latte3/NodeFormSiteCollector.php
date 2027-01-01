<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\Node;
use Latte\Compiler\Nodes\Html\ElementNode;
use Latte\Compiler\Nodes\Php\Expression\BinaryOpNode;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\Php\InterpolatedStringPartNode;
use Latte\Compiler\Nodes\Php\Scalar\InterpolatedStringNode;
use Latte\Compiler\Nodes\Php\ScalarNode;
use Latte\Essential\Nodes\BlockNode;
use Latte\Essential\Nodes\DefineNode;
use Latte\Essential\Nodes\IfNode;
use Nette\Bridges\FormsLatte\Nodes\FieldNNameNode;
use Nette\Bridges\FormsLatte\Nodes\FormContainerNode;
use Nette\Bridges\FormsLatte\Nodes\FormNNameNode;
use Nette\Bridges\FormsLatte\Nodes\FormNode;
use Nette\Bridges\FormsLatte\Nodes\InputErrorNode;
use Nette\Bridges\FormsLatte\Nodes\InputNode;
use Nette\Bridges\FormsLatte\Nodes\LabelNode;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use OriPhpstan\Nette\Latte\Forms\FormFrames;
use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use SplObjectStorage;
use function array_key_last;
use function array_pop;
use function array_reverse;
use function get_object_vars;
use function strtolower;

/**
 * FormSiteScanner over the node tree: the {form}/{formContext}/<form n:name> scopes and the control references in and
 * outside them with their {formContainer} path; nothing is resolved, a name that is not a literal is null.
 */
final class NodeFormSiteCollector
{

	private TagRecorder $recorder;

	private FormFrames $collected;

	/** @var list<array{kind: FormFrames::FRAME_*, node: Node, siteIndex: int, container: string|null, line: int, guard: list<string>|null}> */
	private array $frames = [];

	/** @var SplObjectStorage<ElementNode, list<array{int|string, int}>> */
	private SplObjectStorage $elementReferences;

	public function __construct(TagRecorder $recorder)
	{
		$this->recorder = $recorder;
		$this->collected = new FormFrames();
		$this->elementReferences = new SplObjectStorage();
	}

	public function enter(Node $node): void
	{
		$this->endGuardAtElse($node);
		$record = $this->recorder->recordFor($node);
		if ($record === null) {
			return;
		}

		$line = $record->getLine();
		$this->collected->noteArguments($record->getArgumentsText());

		if ($node instanceof FormNode && self::isScope($node) && $this->insideAForm()) {
			// nette/forms 3.3: {form scope x} inside a form takes the enclosing form's container x.
			$container = $this->namePattern($node->name);
			$this->addReference(ControlReference::KIND_CONTAINER, $container, $line, $record);
			$this->frames[] = $this->frame(FormFrames::FRAME_CONTAINER, $node, 0, $container, null, $line);
			$this->collected->rebindFormVariable();
		} elseif ($node instanceof FormNode || $node instanceof FormNNameNode) {
			$site = $this->collected->openForm(
				$this->literalName($node->name),
				$line,
				$this->frames,
				$node instanceof FormNode && self::isScope($node),
			);
			$this->frames[] = $this->frame(FormFrames::FRAME_FORM, $node, $site, null, null);
		} elseif ($node instanceof FormContainerNode) {
			$container = $this->namePattern($node->name);
			$this->addReference(ControlReference::KIND_CONTAINER, $container, $line, $record);
			$this->frames[] = $this->frame(FormFrames::FRAME_CONTAINER, $node, 0, $container, null, $line);
		} elseif ($node instanceof InputNode) {
			$this->addReference(ControlReference::KIND_INPUT, $this->namePattern($node->name), $line, $record);
		} elseif ($node instanceof LabelNode) {
			$this->addReference(ControlReference::KIND_LABEL, $this->namePattern($node->name), $line, $record);
		} elseif ($node instanceof FieldNNameNode) {
			$this->addReference(
				ControlReference::KIND_NAME_ATTR,
				$this->namePattern($node->name),
				$line,
				$record,
				self::isOfLabel($record),
			);
		} elseif ($node instanceof InputErrorNode) {
			$this->addReference(ControlReference::KIND_INPUT_ERROR, $this->namePattern($node->name), $line, $record);
		} elseif ($node instanceof IfNode) {
			$args = $record->getArgumentsText();
			$checked = $node->ifset ? null : ExistenceGuard::checkedBy($args);
			if ($node->ifset) {
				$this->openGuard($node, $record);
			} elseif ($checked !== null) {
				$this->frames[] = $this->check(FormFrames::FRAME_CHECK, $node, $checked);
			}
		} elseif ($node instanceof BlockNode && $node->block !== null) {
			$name = NodeReader::blockName($node->block);
			if ($name !== null) {
				$this->collected->addBlock(FormOutlet::KIND_BLOCK, $name, $line, $this->frames);
				$this->frames[] = $this->frame(FormFrames::FRAME_BLOCK, $node, 0, $name, null, $line);
			}
		} elseif ($node instanceof DefineNode) {
			$name = NodeReader::blockName($node->block) ?? '';
			$this->collected->addBlock(FormOutlet::KIND_DEFINE, $name, $line, $this->frames);
			$this->frames[] = $this->frame(FormFrames::FRAME_DEFINE, $node, 0, $name, null, $line);
		} elseif (IncludeSiteReader::isIncludeFamily($node) && FormOutlet::isInclude($record->getName())) {
			$this->collected->addInclude($line, $this->frames);
		}
	}

	public function leave(Node $node): void
	{
		while ($this->frames !== [] && $this->frames[array_key_last($this->frames)]['node'] === $node) {
			array_pop($this->frames);
		}
	}

	/**
	 * @return list<FormSite>
	 */
	public function sites(): array
	{
		return $this->collected->sites();
	}

	/**
	 * @return list<FormRegion>
	 */
	public function regions(): array
	{
		return $this->collected->regions();
	}

	private static function isScope(FormNode $node): bool
	{
		return (get_object_vars($node)['mode'] ?? null) === 'scope';
	}

	private static function isOfLabel(TagRecord $record): bool
	{
		$element = $record->getTag()->htmlElement;

		return $element !== null && strtolower($element->name) === 'label';
	}

	private function insideAForm(): bool
	{
		foreach (array_reverse($this->frames) as $frame) {
			if ($frame['kind'] === FormFrames::FRAME_FORM) {
				return true;
			}

			if ($frame['kind'] === FormFrames::FRAME_DEFINE) {
				return false;
			}
		}

		return false;
	}

	/** What the check of an {ifset} proves does not hold in its {else}. */
	private function endGuardAtElse(Node $node): void
	{
		$last = array_key_last($this->frames);
		if (
			$last !== null
			&& $this->frames[$last]['node'] instanceof IfNode
			&& $this->frames[$last]['node']->else === $node
		) {
			$this->frames[$last]['container'] = null;
		}
	}

	private function openGuard(IfNode $node, TagRecord $record): void
	{
		$args = $record->getArgumentsText();
		if (!ExistenceGuard::isComponentCheck($args)) {
			return;
		}

		$guard = ExistenceGuard::pathOf($args);
		$this->frames[] = $this->check(FormFrames::FRAME_GUARD, $node, $args);

		// n:ifset guards its whole element, including an n:name Latte nested the other way round.
		$element = $record->getTag()->htmlElement;
		if (!$record->isAttribute() || $element === null || !$this->elementReferences->contains($element)) {
			return;
		}

		foreach ($this->elementReferences[$element] as $kept) {
			$this->collected->guard($kept, $guard);
		}
	}

	/**
	 * @param ControlReference::KIND_* $kind
	 */
	private function addReference(
		string $kind,
		?string $name,
		int $line,
		TagRecord $record,
		bool $ofLabel = false
	): void
	{
		$kept = $this->collected->addReference($kind, $name, $line, $this->frames, $ofLabel);
		$element = $record->getTag()->htmlElement;
		if ($kept !== null && $record->isAttribute() && $element !== null) {
			$locations = $this->elementReferences->contains($element) ? $this->elementReferences[$element] : [];
			$locations[] = $kept;
			$this->elementReferences[$element] = $locations;
		}
	}

	/**
	 * @param FormFrames::FRAME_GUARD|FormFrames::FRAME_CHECK $kind
	 * @return array{kind: FormFrames::FRAME_*, node: Node, siteIndex: int, container: string|null, line: int, guard: list<string>|null}
	 */
	private function check(string $kind, IfNode $node, string $checked): array
	{
		return $this->frame(
			$kind,
			$node,
			$this->collected->formVariable(),
			ExistenceGuard::receiverOf($checked),
			ExistenceGuard::pathOf($checked),
		);
	}

	/**
	 * @param FormFrames::FRAME_* $kind
	 * @param list<string>|null $guard
	 * @return array{kind: FormFrames::FRAME_*, node: Node, siteIndex: int, container: string|null, line: int, guard: list<string>|null}
	 */
	private function frame(
		string $kind,
		Node $node,
		int $siteIndex,
		?string $container,
		?array $guard,
		int $line = 0
	): array
	{
		return [
			'kind' => $kind,
			'node' => $node,
			'siteIndex' => $siteIndex,
			'container' => $container,
			'line' => $line,
			'guard' => $guard,
		];
	}

	private function literalName(Node $name): ?string
	{
		return ComponentNameSyntax::literalName(
			$name instanceof ExpressionNode ? NodeReader::literalName($name) : null,
		);
	}

	/**
	 * The name pattern of a name, an interpolated string (rows-{$id}, "rows-$id") or a value standing for a name or
	 * a component object ({input $x}); a subtraction (rows-$id) and other operations are no names.
	 */
	private function namePattern(Node $name): ?string
	{
		if (!$name instanceof ExpressionNode || $name instanceof BinaryOpNode) {
			return null;
		}

		if ($name instanceof InterpolatedStringNode) {
			$parts = [];
			foreach ($name->parts as $part) {
				$parts[] = $part instanceof InterpolatedStringPartNode ? [true, $part->value] : [false, ''];
			}

			return ComponentNameSyntax::interpolatedPattern($parts);
		}

		if ($name instanceof ScalarNode) {
			return ComponentNameSyntax::literalName(NodeReader::literalName($name));
		}

		return ComponentNameSyntax::DYNAMIC_SEGMENT;
	}

}
