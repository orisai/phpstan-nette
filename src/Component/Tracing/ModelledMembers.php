<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Component\Adds\ReplacedBodies;
use OriPhpstan\Trace\Model\BodyModelRegistry;
use OriPhpstan\Trace\Model\BodyModels;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ReflectionProvider;
use function ltrim;
use function strtolower;

// A model stands in for the body it replaces (owner's ruling of 2026-11-27): the index reads a first-party class's model
// as the class's code, and not the bodies it replaces.
final class ModelledMembers implements ReplacedBodies
{

	private BodyModelRegistry $models;

	private Parser $parser;

	private ReflectionProvider $reflectionProvider;

	/** @var list<BodyModels> */
	private array $sources;

	/** @var array<string, array{string, array<Node>}>|null */
	private ?array $parsed = null;

	/**
	 * @param list<BodyModels> $sources
	 */
	public function __construct(
		BodyModelRegistry $models,
		Parser $parser,
		ReflectionProvider $reflectionProvider,
		array $sources
	)
	{
		$this->models = $models;
		$this->parser = $parser;
		$this->reflectionProvider = $reflectionProvider;
		$this->sources = $sources;
	}

	public function digest(): string
	{
		return $this->models->digest();
	}

	public function replaced(): array
	{
		$replaced = [];
		foreach ($this->parsed() as [$class, $ast]) {
			foreach ((new NodeFinder())->findInstanceOf($ast, ClassMethod::class) as $method) {
				if ($method->stmts !== null) {
					$replaced[strtolower($class . '::' . $method->name->toString())] = true;
				}
			}
		}

		return $replaced;
	}

	public function firstPartyModels(array $paths): array
	{
		$boundary = VendorBoundary::ofPaths($paths);
		$models = [];
		foreach ($this->parsed() as $file => [$class, $ast]) {
			$classFile = $this->reflectionProvider->hasClass($class)
				? $this->reflectionProvider->getClass($class)->getFileName()
				: null;
			if ($classFile === null || !$boundary->isFirstParty($classFile)) {
				continue;
			}

			$copy = (new NodeTraverser(new CloningVisitor()))->traverse($ast);
			foreach ((new NodeFinder())->findInstanceOf($copy, ClassLike::class) as $node) {
				$node->namespacedName = new FullyQualified($class);
			}

			$models[$file] = $copy;
		}

		return $models;
	}

	/**
	 * @return array<string, array{string, array<Node>}>
	 */
	private function parsed(): array
	{
		if ($this->parsed !== null) {
			return $this->parsed;
		}

		// The class as its source names it: a lower-cased name the autoloader cannot locate is found only once the class
		// was loaded under its own name, so the answer would depend on what the process reflected first.
		$named = [];
		foreach ($this->sources as $source) {
			foreach ($source->modelFiles() as $class => $_) {
				$named[strtolower(ltrim($class, '\\'))] = ltrim($class, '\\');
			}
		}

		$parsed = [];
		foreach ($this->models->byClass() as $lowerClass => $file) {
			$class = $named[$lowerClass] ?? $lowerClass;
			try {
				$parsed[$file] = [$class, $this->parser->parseFile($file)];
			} catch (ParserErrorsException $e) {
				$parsed[$file] = [$class, []];
			}
		}

		return $this->parsed = $parsed;
	}

}
