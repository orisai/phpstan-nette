<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\Node;
use Latte\Compiler\NodeTraverser;
use Latte\Essential\Nodes\BlockNode;
use Latte\Essential\Nodes\DefineNode;
use OriPhpstan\Nette\Latte\Includes\TemplateFacts;
use OriPhpstan\Nette\Latte\Version\ExtractedFacts;

/**
 * Every template fact of one parse from one traversal of the pre-pass node tree, which feeds the event stream and
 * the form-site collector at once.
 */
final class NodeFactsExtractor
{

	public function extract(ParsedTemplate $parsed, string $source, string $relativePath): ExtractedFacts
	{
		$node = $parsed->getNode();
		$recorder = $parsed->getRecorder();
		if ($node === null || $recorder === null) {
			return ExtractedFacts::eager(
				EventDeclarationScanner::empty(),
				new TemplateFacts([], [], [], [], [], [], [], []),
				[],
			);
		}

		$stream = new TemplateEventStream($recorder);
		$forms = new NodeFormSiteCollector($recorder);
		/** @var array{block: list<string>, define: list<string>} $attributeBlocks */
		$attributeBlocks = ['block' => [], 'define' => []];
		(new NodeTraverser())->traverse(
			$node,
			static function (Node $child) use ($stream, $forms, $recorder, &$attributeBlocks): void {
				$block = $child instanceof BlockNode || $child instanceof DefineNode ? $child->block : null;
				$record = $block === null ? null : $recorder->recordFor($child);
				$name = $block === null ? null : NodeReader::blockName($block);
				if ($name !== null && $record !== null && $record->isAttribute()) {
					$attributeBlocks[$child instanceof DefineNode ? 'define' : 'block'][] = $name;
				}

				$stream->enter($child);
				$forms->enter($child);
			},
			static function (Node $child) use ($stream, $forms): void {
				$stream->leave($child);
				$forms->leave($child);
			},
		);
		$events = $stream->events();

		return ExtractedFacts::eager(
			(new EventDeclarationScanner())->scan($events, $parsed->getDeclarations(), $source),
			(new EventFactExtractor())->extract($events, $source, $relativePath, $attributeBlocks),
			$forms->sites(),
			$forms->regions(),
		);
	}

}
