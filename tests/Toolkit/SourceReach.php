<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use function array_keys;
use function array_pop;
use function assert;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function sort;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use const DIRECTORY_SEPARATOR;

final class SourceReach
{

	/** @var array<string, array<string, true>> src-relative file => src-relative files it names */
	private array $edges;

	/** @var list<string> */
	private array $files;

	/**
	 * @param array<string, array<string, true>> $edges
	 * @param list<string> $files
	 */
	private function __construct(array $edges, array $files)
	{
		$this->edges = $edges;
		$this->files = $files;
	}

	/**
	 * @param array<string, string> $roots label (prefixing the relative paths, '' none) => source directory
	 */
	public static function of(array $roots): self
	{
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$fileOf = [];
		$names = [];
		$sources = [];
		foreach ($roots as $label => $srcDir) {
			foreach (Finder::findFiles('*.php')->from($srcDir) as $file) {
				$relative = str_replace(DIRECTORY_SEPARATOR, '/', substr((string) $file, strlen($srcDir) + 1));
				$sources[$label === '' ? $relative : $label . '/' . $relative] = (string) $file;
			}
		}

		foreach ($sources as $relative => $file) {
			$ast = $parser->parse(FileSystem::read($file));
			assert($ast !== null);

			$resolver = new NameResolver();
			$collector = new class ($resolver) extends NodeVisitorAbstract {

				/** @var array<string, true> */
				public array $names = [];

				/** @var list<string> */
				public array $declared = [];

				private NameResolver $resolver;

				public function __construct(NameResolver $resolver)
				{
					$this->resolver = $resolver;
				}

				public function enterNode(Node $node)
				{
					if ($node instanceof Node\Stmt\ClassLike && $node->namespacedName !== null) {
						$this->declared[] = $node->namespacedName->toString();
					}

					if ($node instanceof Node\Name) {
						$this->names[$node->toString()] = true;
					}

					if (
						$node instanceof Node\Scalar\String_
						&& preg_match(
							'~^\\\\?(OriPhpstan\\\\(?:Nette|Trace)\\\\[\\w\\\\]+)~',
							$node->value,
							$match,
						) === 1
					) {
						$this->names[$match[1]] = true;
					}

					foreach ($node->getComments() as $comment) {
						if (!$comment instanceof Doc) {
							continue;
						}

						preg_match_all('~@[\\w-]+[ \\t]+([^\\n]*)~', $comment->getText(), $tags);
						foreach ($tags[1] as $tag) {
							preg_match_all('~(?<![\\w\\\\$])\\\\?[A-Z]\\w*(?:\\\\\\w+)*~', $tag, $found);
							foreach ($found[0] as $name) {
								$resolved = $name[0] === '\\'
									? ltrim($name, '\\')
									: $this->resolver->getNameContext()->getResolvedClassName(new Node\Name($name))
									->toString();
								$this->names[$resolved] = true;
							}
						}
					}

					return null;
				}

			};

			$traverser = new NodeTraverser();
			$traverser->addVisitor($resolver);
			$traverser->addVisitor($collector);
			$traverser->traverse($ast);

			foreach ($collector->declared as $class) {
				$fileOf[$class] = $relative;
			}

			$names[$relative] = $collector->names;
		}

		$edges = [];
		foreach ($names as $relative => $named) {
			$edges[$relative] = [];
			foreach ($named as $name => $_) {
				$target = $fileOf[$name] ?? null;
				if ($target !== null && $target !== $relative) {
					$edges[$relative][$target] = true;
				}
			}
		}

		$files = array_keys($names);
		sort($files);

		return new self($edges, $files);
	}

	/**
	 * @return list<string> src-relative files the files under $directory name, transitively, themselves included
	 */
	public function from(string $directory): array
	{
		$todo = [];
		foreach ($this->files as $file) {
			if (strpos($file, $directory . '/') === 0) {
				$todo[] = $file;
			}
		}

		$seen = [];
		foreach ($todo as $file) {
			$seen[$file] = true;
		}

		while ($todo !== []) {
			$file = array_pop($todo);
			foreach ($this->edges[$file] as $target => $_) {
				if (!isset($seen[$target])) {
					$seen[$target] = true;
					$todo[] = $target;
				}
			}
		}

		$reached = array_keys($seen);
		sort($reached);

		return $reached;
	}

}
