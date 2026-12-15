<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\CompileException;
use Latte\Compiler\Tag;
use Latte\Compiler\TagParser;
use Latte\Compiler\Token;
use LogicException;

/**
 * What TagRecorder saw of one tag while Latte parsed it: the tag, every intermediate tag sent into its parser
 * and whether a closing tag ended it, with the tag's token stream to re-measure an expression against the source.
 */
final class TagRecord
{

	private Tag $tag;

	/** @var list<Tag> */
	private array $intermediateTags = [];

	private ?Tag $closingTag = null;

	public function __construct(Tag $tag)
	{
		$this->tag = $tag;
	}

	public function endTag(Tag $tag): void
	{
		if ($tag->closing) {
			$this->closingTag = $tag;
		} elseif ($tag !== $this->tag) {
			$this->intermediateTags[] = $tag;
		}
	}

	public function getTag(): Tag
	{
		return $this->tag;
	}

	public function getName(): string
	{
		return $this->tag->name;
	}

	public function isAttribute(): bool
	{
		return $this->tag->isNAttribute();
	}

	public function getLine(): int
	{
		return $this->tag->position->line;
	}

	public function getColumn(): int
	{
		return $this->tag->position->column;
	}

	public function getOffset(): int
	{
		return $this->tag->position->offset;
	}

	public function getArgumentsText(): string
	{
		return $this->tag->parser->text;
	}

	public function hasBody(): bool
	{
		return $this->closingTag !== null;
	}

	public function getClosingTag(): ?Tag
	{
		return $this->closingTag;
	}

	/**
	 * @return list<Tag>
	 */
	public function getIntermediateTags(): array
	{
		return $this->intermediateTags;
	}

	/** Template offset of the tag's End token: the closing brace, or the end of an attribute value. */
	public function getEndOffset(): int
	{
		$stream = $this->tag->parser->stream;
		$save = $stream->getIndex();
		while (!$stream->is(Token::End)) {
			$stream->consume(); // @codeCoverageIgnore Latte consumes a tag's arguments up to the End token
		}

		$end = $this->offsetOf($stream->peek());
		$stream->seek($save);

		return $end;
	}

	/**
	 * Replays the tag's argument grammar up to and including its name expression.
	 *
	 * @param callable(TagParser): void $prefix consumes what the tag's create() consumes before the name
	 * @return array{int, int}|null the expression's [start, end) template offsets, null when the arguments hold none
	 */
	public function measureNameExpression(callable $prefix): ?array
	{
		$parser = $this->tag->parser;
		$stream = $parser->stream;
		$save = $stream->getIndex();

		try {
			$stream->seek(0);
			$prefix($parser);
			if ($parser->isEnd()) {
				return null; // @codeCoverageIgnore the replayed grammar of a parsed tag reaches its name
			}

			$start = $this->offsetOf($stream->peek());
			$parser->parseUnquotedStringOrExpression();

			return [$start, $this->offsetOf($stream->peek())];
		} catch (CompileException $e) { // @codeCoverageIgnore the replayed grammar of a parsed tag parses
			return null; // @codeCoverageIgnore the replayed grammar of a parsed tag parses
		} finally {
			$stream->seek($save);
		}
	}

	/**
	 * The template offset of a token; only synthetic tokens have no position, and none reach a tag's own stream
	 * (Latte 3.0's TokenStream::peek() is nullable past the end, 3.1's is not).
	 */
	private function offsetOf(?Token $token): int
	{
		if ($token === null || $token->position === null) {
			// @codeCoverageIgnoreStart a lexer token carries its position
			throw new LogicException('A lexer token carries its position.');
			// @codeCoverageIgnoreEnd
		}

		return $token->position->offset;
	}

}
