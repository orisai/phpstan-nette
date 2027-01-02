<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\Node;
use Latte\Compiler\Nodes\Php\ExpressionNode;
use Latte\Compiler\Nodes\Php\ModifierNode;
use Latte\Compiler\PrintContext;
use Latte\Compiler\TagParser;
use Latte\Essential\Nodes\EmbedNode;
use Latte\Essential\Nodes\ExtendsNode;
use Latte\Essential\Nodes\ImportNode;
use Latte\Essential\Nodes\IncludeBlockNode;
use Latte\Essential\Nodes\IncludeFileNode;
use Latte\Sandbox\Nodes\SandboxNode;
use OriPhpstan\Nette\Latte\Includes\IncludePath;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\PathPattern;
use OriPhpstan\Nette\Latte\Includes\TemplateFacts;
use function in_array;
use function ltrim;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

/**
 * Reads the IncludeTarget of an include-family tag as Latte 2's token extractor did: the target word as written,
 * classified by the node Latte 3 chose, and the argument text before the escape-filter suffix.
 */
final class IncludeSiteReader
{

	private const LAYOUT_TAGS = ['extends', 'layout'];

	public static function isIncludeFamily(Node $node): bool
	{
		return $node instanceof IncludeFileNode
			|| $node instanceof IncludeBlockNode
			|| $node instanceof EmbedNode
			|| $node instanceof ExtendsNode
			|| $node instanceof ImportNode
			|| $node instanceof SandboxNode;
	}

	/**
	 * @return TemplateFacts::LAYOUT_MODE_*
	 */
	public static function layoutMode(TagRecord $record): string
	{
		$args = trim($record->getArgumentsText());
		if ($args === TemplateFacts::LAYOUT_MODE_NONE) {
			return TemplateFacts::LAYOUT_MODE_NONE;
		}

		if ($args === TemplateFacts::LAYOUT_MODE_AUTO) {
			return TemplateFacts::LAYOUT_MODE_AUTO;
		}

		return TemplateFacts::LAYOUT_MODE_DECLARED;
	}

	public static function read(
		Node $node,
		TagRecord $record,
		string $source,
		string $projectRelativePath
	): ?IncludeTarget
	{
		$tag = $record->getName();
		if (
			in_array($tag, self::LAYOUT_TAGS, true)
			&& in_array(trim($record->getArgumentsText()), ['none', 'auto'], true)
		) {
			return null;
		}

		$span = $record->measureNameExpression(self::prefixFor($node));
		$word = SourceText::slice($source, $span) ?? self::printedName($node);
		if ($word === null) {
			return null; // @codeCoverageIgnore the name of a tag Latte parsed is measured
		}

		if ($node instanceof IncludeBlockNode && $node->from !== null) {
			return self::readBlockFrom(
				$node,
				$record,
				$source,
				$projectRelativePath,
				self::isEnclosingWord($word) ? (string) self::enclosingBlock($node) : $word,
			);
		}

		$argsSource = $span === null ? '' : self::argsSource($node, $record, $source, $span[1]);

		if ($node instanceof IncludeFileNode && $node->mode === 'includeblock') {
			$tag = 'includeblock';
		}

		if ($node instanceof IncludeBlockNode && self::isEnclosingWord($word)) {
			return IncludeTarget::ofEnclosingBlock(
				$tag,
				ltrim($word, '#'),
				self::enclosingBlock($node),
				$argsSource,
				$record->getLine(),
			);
		}

		$isBlockMode = $node instanceof IncludeBlockNode || ($node instanceof EmbedNode && $node->mode === 'block');
		$patterns = self::patterns(self::nameExpression($node));
		if (PathPattern::isComputed($word, $patterns)) {
			return new IncludeTarget(
				$tag,
				IncludeTarget::KIND_DYNAMIC,
				$word,
				null,
				$argsSource,
				$record->getLine(),
				null,
				null,
				$isBlockMode ? [] : $patterns,
			);
		}

		if ($isBlockMode) {
			return new IncludeTarget(
				$tag,
				IncludeTarget::KIND_STATIC_BLOCK,
				ltrim(PathPattern::exact($patterns) ?? self::dequote($word), '#'),
				null,
				$argsSource,
				$record->getLine(),
			);
		}

		$literal = PathPattern::exact($patterns) ?? self::dequote($word);

		return new IncludeTarget(
			$tag,
			IncludeTarget::KIND_STATIC_FILE,
			$literal,
			IncludePath::normalize($projectRelativePath, $literal),
			$argsSource,
			$record->getLine(),
		);
	}

	private static function isEnclosingWord(string $word): bool
	{
		return in_array(ltrim($word, '#'), IncludeTarget::ENCLOSING_WORDS, true);
	}

	/**
	 * The name Latte gave `{include parent}` or `{include this}`: of the block the tag is in.
	 */
	private static function enclosingBlock(IncludeBlockNode $node): ?string
	{
		$patterns = self::patterns($node->name);

		return PathPattern::exact($patterns);
	}

	/**
	 * Reads `{include block from file}`, which renders the block of a new template of the file: the site is the file's
	 * edge.
	 */
	private static function readBlockFrom(
		IncludeBlockNode $node,
		TagRecord $record,
		string $source,
		string $projectRelativePath,
		string $blockWord
	): IncludeTarget
	{
		$prefix = self::prefixFor($node);
		$span = $record->measureNameExpression(static function (TagParser $parser) use ($prefix): void {
			$prefix($parser);
			$parser->parseUnquotedStringOrExpression();
			$parser->stream->tryConsume('from');
		});
		$from = $node->from;
		$fileWord = SourceText::slice($source, $span) ?? ($from === null ? '' : $from->print(new PrintContext()));
		$argsSource = $span === null ? '' : self::argsSource($node, $record, $source, $span[1]);

		$patterns = self::patterns($from);
		$blockPatterns = self::patterns($node->name);
		$blockName = PathPattern::isComputed($blockWord, $blockPatterns)
			? null
			: ltrim(PathPattern::exact($blockPatterns) ?? self::dequote($blockWord), '#');
		if ($blockName === null || PathPattern::isComputed($fileWord, $patterns)) {
			return new IncludeTarget(
				$record->getName(),
				IncludeTarget::KIND_DYNAMIC,
				$fileWord,
				null,
				$argsSource,
				$record->getLine(),
				$blockName,
				null,
				$patterns,
			);
		}

		$literal = PathPattern::exact($patterns) ?? self::dequote($fileWord);

		return new IncludeTarget(
			$record->getName(),
			IncludeTarget::KIND_STATIC_FILE,
			$literal,
			IncludePath::normalize($projectRelativePath, $literal),
			$argsSource,
			$record->getLine(),
			$blockName,
		);
	}

	/**
	 * @return callable(TagParser): void what the node's create() consumes before its name expression
	 */
	private static function prefixFor(Node $node): callable
	{
		if ($node instanceof IncludeBlockNode) {
			return static function (TagParser $parser): void {
				if ($parser->tryConsumeTokenBeforeUnquotedString('block') === null) {
					$parser->stream->tryConsume('#');
				}
			};
		}

		if ($node instanceof IncludeFileNode) {
			return static function (TagParser $parser): void {
				$parser->tryConsumeTokenBeforeUnquotedString('file');
			};
		}

		if ($node instanceof EmbedNode) {
			return static function (TagParser $parser): void {
				$parser->tryConsumeTokenBeforeUnquotedString('block', 'file');
			};
		}

		return static function (TagParser $parser): void {
		};
	}

	/** @codeCoverageIgnore the fallback of a name measureNameExpression() always measures */
	private static function printedName(Node $node): ?string
	{
		$expression = self::nameExpression($node);

		return $expression === null ? null : $expression->print(new PrintContext());
	}

	/**
	 * @return list<string>
	 */
	private static function patterns(?ExpressionNode $path): array
	{
		return $path === null ? [] : PathPattern::ofExpression($path->print(new PrintContext()));
	}

	private static function nameExpression(Node $node): ?ExpressionNode
	{
		if ($node instanceof IncludeFileNode || $node instanceof ImportNode || $node instanceof SandboxNode) {
			return $node->file;
		}

		if ($node instanceof IncludeBlockNode || $node instanceof EmbedNode) {
			return $node->name;
		}

		if ($node instanceof ExtendsNode) {
			return $node->extends;
		}

		return null;
	}

	/**
	 * The argument text after the name up to the filter suffix, without the separating comma, as Latte 2's
	 * fetchWord() read it.
	 */
	private static function argsSource(Node $node, TagRecord $record, string $source, int $nameEnd): string
	{
		$end = $record->getEndOffset();
		$modifier = $node instanceof IncludeFileNode || $node instanceof IncludeBlockNode ? $node->modifier : null;
		if ($modifier instanceof ModifierNode && $modifier->position !== null) {
			$end = $modifier->position->offset;
		}

		$args = trim(substr($source, $nameEnd, $end - $nameEnd));
		if ($node instanceof IncludeFileNode && $node->mode === 'includeblock') {
			$args = trim((string) preg_replace('~^with\s+blocks~', '', $args));
		}

		if ($args !== '' && $args[0] === ',') {
			$args = trim(substr($args, 1));
		}

		return $args;
	}

	private static function dequote(string $value): string
	{
		$length = strlen($value);
		if ($length >= 2 && ($value[0] === "'" || $value[0] === '"') && $value[$length - 1] === $value[0]) {
			return substr($value, 1, -1);
		}

		return $value;
	}

}
