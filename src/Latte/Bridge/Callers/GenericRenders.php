<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use function in_array;
use function is_string;
use function preg_match;
use function stripos;

/**
 * The parameters a method's `@orisai-nette-latte-generic-render $parameter` tags name: the template objects it renders or
 * passes on as its callers pass them.
 */
final class GenericRenders
{

	public const TAG = '@orisai-nette-latte-generic-render';

	private Lexer $lexer;

	private PhpDocParser $parser;

	public function __construct(Lexer $lexer, PhpDocParser $parser)
	{
		$this->lexer = $lexer;
		$this->parser = $parser;
	}

	/**
	 * @param string|false|null $docComment
	 * @return list<string|null> the name of each tag's parameter, without the `$`; null for a tag naming none
	 */
	public function tagsOf($docComment): array
	{
		if (!is_string($docComment) || stripos($docComment, self::TAG) === false) {
			return [];
		}

		$node = $this->parser->parse(new TokenIterator($this->lexer->tokenize($docComment)));
		$names = [];
		foreach ($node->getTagsByName(self::TAG) as $tag) {
			$names[] = $tag->value instanceof GenericTagValueNode
				&& preg_match(
					'~^\$([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)(?:\s|$)~',
					$tag->value->value,
					$match,
				) === 1
					? $match[1]
					: null;
		}

		return $names;
	}

	/**
	 * @param string|false|null $docComment
	 */
	public function names($docComment, string $parameter): bool
	{
		return in_array($parameter, $this->tagsOf($docComment), true);
	}

}
