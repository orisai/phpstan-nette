<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use Nette\Utils\Helpers;
use OriPhpstan\Trace\Support\WrittenTag;
use OriPhpstan\Trace\Support\WrittenTags;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Trait_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use function array_keys;
use function sprintf;
use function strpos;

/**
 * Checks every tag of the library where it is written: its name, its place and what it says.
 */
final class TagCheck
{

	public const Prefix = '@orisai-nette-';

	/** @var array<string, array{TagChecks, TagPlace}> by tag */
	private array $places = [];

	/**
	 * @param array<TagChecks> $areas
	 */
	public function __construct(array $areas)
	{
		foreach ($areas as $area) {
			foreach ($area->getPlaces() as $place) {
				$this->places[$place->getTag()] = [$area, $place];
			}
		}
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
		foreach (WrittenTags::ofFile($file, $nodes, self::Prefix) as $tag) {
			$name = $tag->getName();
			if (!isset($this->places[$name])) {
				$suggestion = Helpers::getSuggestion(array_keys($this->places), $name);
				$violations[] = [
					$tag->getLine(),
					new TagViolation(
						'orisai.nette.unknownTag',
						sprintf('Unknown PHPDoc tag %s.', $name),
						$suggestion === null ? null : sprintf('Did you mean %s?', $suggestion),
					),
				];

				continue;
			}

			[$area, $place] = $this->places[$name];
			$reason = $area->isEnabled() ? self::elsewhere($tag, $place) : null;
			if ($reason !== null) {
				$declaration = $tag->getDeclaration();
				$violations[] = [
					$declaration === null ? $tag->getLine() : $declaration->getStartLine(),
					self::misplaced($area, $name, $reason),
				];
			}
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
		foreach ($this->written($docComment, TagPlace::OnClass) as [$area, $place, $count]) {
			$tag = $place->getTag();
			$reason = $area->classMisplacement($tag, $docComment, $class, $scope);
			$violations = [
				...$violations,
				...($reason !== null
					? [self::misplaced($area, $tag, $reason)]
					: [
						...self::duplicate($area, $place, $count),
						...$area->classViolations($tag, $docComment, $class, $scope === null),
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
		foreach ($this->written($docComment, TagPlace::OnMethod) as [$area, $place, $count]) {
			$tag = $place->getTag();
			$reason = $area->methodMisplacement($tag, $docComment, $class, $method);
			$violations = [
				...$violations,
				...($reason !== null
					? [self::misplaced($area, $tag, $reason)]
					: [
						...self::duplicate($area, $place, $count),
						...$area->methodViolations($tag, $docComment, $class, $method, $inStub),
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
		foreach ($this->written($docComment, TagPlace::OnMethod) as [$area, $place]) {
			$violations[] = self::misplaced(
				$area,
				$place->getTag(),
				$class->getDisplayName() . ' declares no method ' . $method . '()',
			);
		}

		return $violations;
	}

	/**
	 * The tags of a docblock read on such a declaration.
	 *
	 * @param TagPlace::OnClass|TagPlace::OnMethod $declaration
	 * @return list<array{TagChecks, TagPlace, int}> each with the number of its occurrences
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
		foreach ($this->places as $name => [$area, $place]) {
			if (isset($counts[$name]) && $area->isEnabled() && $place->allows($declaration)) {
				$written[] = [$area, $place, $counts[$name]];
			}
		}

		return $written;
	}

	private static function elsewhere(WrittenTag $tag, TagPlace $place): ?string
	{
		$declaration = $tag->getDeclaration();
		if ($declaration instanceof ClassMethod) {
			return $place->allows(TagPlace::OnMethod) ? null : $place->getReason();
		}

		if ($declaration instanceof Trait_ && $place->allows(TagPlace::OnClass)) {
			return 'a class does not inherit it from the trait ' . $declaration->name;
		}

		return $declaration instanceof ClassLike && $place->allows(TagPlace::OnClass) ? null : $place->getReason();
	}

	/**
	 * @return list<TagViolation>
	 */
	private static function duplicate(TagChecks $area, TagPlace $place, int $count): array
	{
		return $count === 1 || $place->isRepeatable()
			? []
			: [
				new TagViolation(
					$area->getIdentifierPrefix() . '.duplicateTag',
					sprintf(
						'%s is written %d times in one docblock; only the first is in effect.',
						$place->getTag(),
						$count,
					),
				),
			];
	}

	private static function misplaced(TagChecks $area, string $tag, string $reason): TagViolation
	{
		return new TagViolation(
			$area->getIdentifierPrefix() . '.misplacedTag',
			sprintf('%s has no effect: %s.', $tag, $reason),
		);
	}

}
