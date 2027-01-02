<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Trace\Support\PackageTag;
use OriPhpstan\Trace\Support\TagRegistry;
use OriPhpstan\Trace\Support\TagViolation;
use OriPhpstan\Trace\Support\WrittenTags;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use function strpos;

/**
 * Checks every tag of the library where it is written: its name, its place and what it says.
 */
final class TagCheck
{

	public const Prefix = '@orisai-nette-';

	private TagRegistry $registry;

	/** @var array<string, array{TagChecks, PackageTag}> by tag */
	private array $tags = [];

	/**
	 * @param array<TagChecks> $areas
	 */
	public function __construct(array $areas)
	{
		$tags = [];
		foreach ($areas as $area) {
			foreach ($area->getTags() as $tag) {
				$this->tags[$tag->getName()] = [$area, $tag];
				$tags[] = $tag;
			}
		}

		$this->registry = new TagRegistry(self::Prefix, 'orisai.nette.unknownTag', $tags);
	}

	/**
	 * The tags of a file of an unknown name, and those on what no tag of their name is read on.
	 *
	 * @param array<Node> $nodes
	 * @return list<array{int, TagViolation}> each with its line
	 */
	public function ofFile(string $file, array $nodes): array
	{
		$violations = [];
		foreach ($this->registry->writtenIn($file, $nodes) as $written) {
			$violation = $this->registry->check($written);
			if ($violation === null) {
				continue;
			}

			$declaration = $written->getDeclaration();
			$violations[] = [
				$declaration === null || !$this->registry->knows($written->getName())
					? $written->getLine()
					: $declaration->getStartLine(),
				$violation,
			];
		}

		return $violations;
	}

	/**
	 * @param Scope|null $scope null in a stub file
	 * @return list<TagViolation>
	 */
	public function ofClass(string $docComment, ClassReflection $class, ?Scope $scope): array
	{
		$violations = [];
		foreach ($this->written($docComment, PackageTag::OnClass) as [$area, $tag, $count]) {
			$reason = $area->classMisplacement($tag->getName(), $docComment, $class, $scope);
			$violations = [
				...$violations,
				...($reason !== null
					? [$tag->misplaced($reason)]
					: [
						...self::repeated($tag, $count),
						...$area->classViolations($tag->getName(), $docComment, $class, $scope === null),
					]),
			];
		}

		return $violations;
	}

	/**
	 * @param ClassReflection $class the class the method is analysed in
	 * @return list<TagViolation>
	 */
	public function ofMethod(
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method,
		bool $inStub
	): array
	{
		$violations = [];
		foreach ($this->written($docComment, PackageTag::OnMethod) as [$area, $tag, $count]) {
			$reason = $area->methodMisplacement($tag->getName(), $docComment, $class, $method);
			$violations = [
				...$violations,
				...($reason !== null
					? [$tag->misplaced($reason)]
					: [
						...self::repeated($tag, $count),
						...$area->methodViolations($tag->getName(), $docComment, $class, $method, $inStub),
					]),
			];
		}

		return $violations;
	}

	/**
	 * The tags a stub file writes on a method the class does not declare.
	 *
	 * @return list<TagViolation>
	 */
	public function ofUndeclaredMethod(string $docComment, ClassReflection $class, string $method): array
	{
		$violations = [];
		foreach ($this->written($docComment, PackageTag::OnMethod) as [, $tag]) {
			$violations[] = $tag->misplaced(
				$class->getDisplayName() . ' declares no method ' . $method . '()',
			);
		}

		return $violations;
	}

	/**
	 * The tags of a docblock read on such a declaration.
	 *
	 * @param PackageTag::OnClass|PackageTag::OnMethod $declaration
	 * @return list<array{TagChecks, PackageTag, int}> each with the number of its occurrences
	 */
	private function written(string $docComment, int $declaration): array
	{
		if (strpos($docComment, self::Prefix) === false) {
			return [];
		}

		$counts = [];
		foreach (WrittenTags::ofText($docComment, self::Prefix) as [$name]) {
			$counts[$name] = ($counts[$name] ?? 0) + 1;
		}

		$written = [];
		foreach ($this->tags as $name => [$area, $tag]) {
			if (isset($counts[$name]) && $tag->isEnabled() && ($tag->getTargets() & $declaration) !== 0) {
				$written[] = [$area, $tag, $counts[$name]];
			}
		}

		return $written;
	}

	/**
	 * @return list<TagViolation>
	 */
	private static function repeated(PackageTag $tag, int $count): array
	{
		$violation = $tag->repeated($count);

		return $violation === null ? [] : [$violation];
	}

}
