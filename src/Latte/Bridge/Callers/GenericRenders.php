<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Support\Tag\InheritedTags;
use OriPhpstan\Nette\Support\Tag\TagDeclaration;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use PHPStan\PhpDocParser\Ast\PhpDoc\GenericTagValueNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\Reflection\MethodReflection;
use function array_keys;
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

	private TagFiles $files;

	public function __construct(Lexer $lexer, PhpDocParser $parser, TagFiles $files)
	{
		$this->lexer = $lexer;
		$this->parser = $parser;
		$this->files = $files;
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
	 * The tags in effect on the method: its own, else the ones it inherits, named by its own parameters.
	 *
	 * @return list<string|null> as tagsOf()
	 */
	public function effectiveTagsOf(MethodReflection $method): array
	{
		if (!$this->files->mayWrite($method->getDeclaringClass(), self::TAG)) {
			return [];
		}

		$resolved = InheritedTags::resolve(new GenericRenderTag($this), $method);
		$own = $resolved->getOwn();
		if ($own !== null) {
			return $this->tagsOf($own->getDocComment());
		}

		$effective = $resolved->getEffective();
		$value = $effective === null ? null : $effective->getValue();
		if (!$value instanceof GenericRenderValue) {
			return [];
		}

		$parameters = $method->getVariants()[0]->getParameters();
		$names = [];
		foreach (array_keys($value->getParameters()) as $position) {
			$names[] = isset($parameters[$position]) ? $parameters[$position]->getName() : null;
		}

		return $names;
	}

	/**
	 * The declaration the method inherits its tags from, where it has none of its own.
	 */
	public function inheritedFrom(MethodReflection $method): ?TagDeclaration
	{
		if (!$this->files->mayWrite($method->getDeclaringClass(), self::TAG)) {
			return null;
		}

		$resolved = InheritedTags::resolve(new GenericRenderTag($this), $method);

		return $resolved->getOwn() === null ? $resolved->getEffective() : null;
	}

	public function names(MethodReflection $method, string $parameter): bool
	{
		return in_array($parameter, $this->effectiveTagsOf($method), true);
	}

}
