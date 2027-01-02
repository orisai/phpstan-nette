<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Support\TagViolation;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports what TagCheckRule and the rules of the areas report of a tag written where it is read, in the stub files,
 * which PHPStan analyses by no rule.
 *
 * @implements Rule<CollectedDataNode>
 */
final class StubTagCheckRule implements Rule
{

	private TagCheck $check;

	private TagFiles $files;

	private ReflectionProvider $reflectionProvider;

	private bool $checksShipped;

	/**
	 * @param bool $checksShipped whether the stub files of the library are checked too
	 */
	public function __construct(
		TagCheck $check,
		TagFiles $files,
		ReflectionProvider $reflectionProvider,
		bool $checksShipped
	)
	{
		$this->check = $check;
		$this->files = $files;
		$this->reflectionProvider = $reflectionProvider;
		$this->checksShipped = $checksShipped;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$errors = [];
		foreach ($this->files->getTaggedStubs($this->checksShipped) as $file => $nodes) {
			$violations = $this->check->ofFile($file, $nodes);
			foreach ((new NodeFinder())->findInstanceOf($nodes, ClassLike::class) as $classLike) {
				$violations = [...$violations, ...$this->ofClassLike($classLike)];
			}

			foreach ($violations as [$line, $violation]) {
				$builder = RuleErrorBuilder::message($violation->getMessage())
					->identifier($violation->getIdentifier())
					->file($file)
					->line($line);
				$tip = $violation->getTip();
				$errors[] = ($tip === null ? $builder : $builder->tip($tip))->build();
			}
		}

		return $errors;
	}

	/**
	 * @return list<array{int, TagViolation}>
	 */
	private function ofClassLike(ClassLike $node): array
	{
		$name = DeclaredNames::ofClass($node);
		if ($name === null || !$this->reflectionProvider->hasClass($name)) {
			return [];
		}

		$class = $this->reflectionProvider->getClass($name);
		$violations = [];
		$docComment = $node->getDocComment();
		if ($docComment !== null) {
			foreach ($this->check->ofClass($docComment->getText(), $class, null) as $violation) {
				$violations[] = [$node->getStartLine(), $violation];
			}
		}

		foreach ($node->getMethods() as $method) {
			$docComment = $method->getDocComment();
			$methodName = $method->name->toString();
			if ($docComment === null) {
				continue;
			}

			$found = $class->hasNativeMethod($methodName)
				? $this->check->ofMethod($docComment->getText(), $class, $class->getNativeMethod($methodName), true)
				: $this->check->ofUndeclaredMethod($docComment->getText(), $class, $methodName);
			foreach ($found as $violation) {
				$violations[] = [$method->getStartLine(), $violation];
			}
		}

		return $violations;
	}

}
