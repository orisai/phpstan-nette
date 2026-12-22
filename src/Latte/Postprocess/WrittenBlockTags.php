<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use PhpParser\Comment\Doc;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use function in_array;
use function preg_match;
use function preg_replace;
use function strlen;
use function strpos;
use function substr;

/**
 * The tag a block of a dynamic name was written with, kept in the doc comment of its method: the constant naming the
 * methods of the blocks lists static names only.
 */
final class WrittenBlockTags
{

	/** The class constant mapping block names to their methods, per Latte line. */
	public const CONSTANTS = ['Blocks', 'BLOCKS'];

	/** @var array<string, string> */
	private array $tags = [];

	private function __construct()
	{
	}

	public static function read(Class_ $class): self
	{
		$tags = new self();
		$listed = self::listedMethods($class);
		foreach ($class->getMethods() as $method) {
			$name = $method->name->toString();
			$comment = $method->getDocComment();
			if (
				$comment !== null
				&& !isset($listed[$name])
				&& strpos($name, 'block') === 0
				&& preg_match('~^/\*\* (.+) on line \d+ \*/$~Ds', $comment->getText(), $match) === 1
			) {
				$tags->tags[$name] = (string) preg_replace('~\s+~', ' ', $match[1]);
			}
		}

		return $tags;
	}

	public function restore(Class_ $class): void
	{
		foreach ($class->getMethods() as $method) {
			$tag = $this->tags[$method->name->toString()] ?? null;
			if ($tag !== null) {
				self::describe($method, $tag);
			}
		}
	}

	private static function describe(ClassMethod $method, string $tag): void
	{
		$comment = $method->getDocComment();
		$rest = $comment === null ? "\n */" : substr($comment->getText(), strlen('/**'));
		$method->setDocComment(new Doc("/**\n * " . $tag . $rest));
	}

	/**
	 * @return array<string, true>
	 */
	private static function listedMethods(Class_ $class): array
	{
		$listed = [];
		foreach ($class->getConstants() as $constants) {
			foreach ($constants->consts as $constant) {
				if (
					!in_array(
						$constant->name->toString(),
						self::CONSTANTS,
						true,
					)
					|| !$constant->value instanceof Array_
				) {
					continue;
				}

				foreach ((new NodeFinder())->findInstanceOf($constant->value, String_::class) as $string) {
					$listed[$string->value] = true;
				}
			}
		}

		return $listed;
	}

}
