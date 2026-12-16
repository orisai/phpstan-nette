<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use LogicException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_values;
use function implode;
use function sprintf;
use function strpos;
use function trim;

/**
 * Reports a method tag of an override incompatible with a tag of a method it overrides, and an override without the
 * tag inheriting tags that disagree.
 *
 * @implements Rule<InClassMethodNode>
 */
final class TagOverrideRule implements Rule
{

	/** @var list<MethodTags> */
	private array $areas;

	/** @var list<MethodTag>|null */
	private ?array $tags = null;

	private TagFiles $files;

	/**
	 * @param list<MethodTags> $areas
	 */
	public function __construct(array $areas, TagFiles $files)
	{
		$this->areas = $areas;
		$this->files = $files;
	}

	public function getNodeType(): string
	{
		return InClassMethodNode::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$class = $node->getClassReflection();
		$name = $node->getMethodReflection()->getName();
		if (!$class->hasNativeMethod($name)) {
			return []; // @codeCoverageIgnore PHPStan analyses only the methods the class keeps
		}

		$tags = $this->enabledTags();
		if ($tags === [] || !$this->files->mayWrite($class, '@orisai-')) {
			return [];
		}

		$docComments = $this->docCommentsAlong($class, $name);
		if ($docComments === []) {
			return [];
		}

		$method = $class->getNativeMethod($name);
		$errors = [];
		foreach ($tags as $tag) {
			if (!self::isWrittenInAny($tag, $docComments)) {
				continue;
			}

			$resolved = InheritedTags::resolve($tag, $method);
			foreach ($this->check($tag, $resolved) as $error) {
				$errors[] = $error;
			}

			foreach ($this->checkUntagged($tag, $resolved) as $error) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	/**
	 * @return list<MethodTag>
	 */
	private function enabledTags(): array
	{
		if ($this->tags !== null) {
			return $this->tags;
		}

		$tags = [];
		foreach ($this->areas as $area) {
			if ($area->isEnabled()) {
				foreach ($area->getMethodTags() as $tag) {
					$tags[] = $tag;
				}
			}
		}

		return $this->tags = $tags;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function check(MethodTag $tag, ResolvedTag $resolved): array
	{
		$own = $resolved->getOwn();
		$valid = $resolved->getValidInherited();
		if ($own === null) {
			if (!$resolved->isConflicting()) {
				return [];
			}

			$first = $valid[0];
			foreach ($valid as $other) {
				if (!self::value($other)->equals(self::value($first))) {
					return [
						RuleErrorBuilder::message(sprintf(
							'%s inherits %s %s from %s and %s %s from %s; declare one compatible with both.',
							$this->methodOf($resolved),
							$tag->getName(),
							self::value($first)->describe(),
							$first->describeMethod(),
							$tag->getName(),
							self::value($other)->describe(),
							$other->describeMethod(),
						))
							->identifier($tag->getIdentifierPrefix() . '.conflictingInheritedTags')
							->build(),
					];
				}
			}
		}

		$ownValue = $own === null ? null : $own->getValue();
		if ($own === null || $ownValue === null) {
			return [];
		}

		$errors = [];
		foreach ($valid as $overridden) {
			$reason = $tag->incompatibility($ownValue, self::value($overridden));
			if ($reason === null) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'%s %s of %s is incompatible with %s %s of %s: %s.',
				$tag->getName(),
				$ownValue->describe(),
				$own->describeMethod(),
				$tag->getName(),
				self::value($overridden)->describe(),
				$overridden->describeMethod(),
				$reason,
			))
				->identifier($tag->getIdentifierPrefix() . '.incompatibleTagOverride')
				->tip(self::partsTip($tag))
				->build();
		}

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function checkUntagged(MethodTag $tag, ResolvedTag $resolved): array
	{
		$own = $resolved->getOwn();
		$ownValue = $own === null ? null : $own->getValue();
		if ($own === null || $ownValue === null) {
			return [];
		}

		$errors = [];
		foreach (InheritedTags::untaggedOverridden($tag, $resolved->getMethod()) as $overridden) {
			$reason = $tag->untaggedIncompatibility($ownValue, $resolved->getMethod(), $overridden);
			if ($reason === null) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'%s of %s is incompatible with %s::%s(), which declares no %s: %s.',
				trim($tag->getName() . ' ' . $ownValue->describe()),
				$own->describeMethod(),
				$overridden->getDeclaringClass()->getName(),
				$overridden->getName(),
				$tag->getName(),
				$reason,
			))
				->identifier($tag->getIdentifierPrefix() . '.incompatibleTagOverride')
				->tip('Declare the tag on the overridden method, upstream or in a stub file.')
				->build();
		}

		return $errors;
	}

	/**
	 * @return list<string> the docblocks spelling a tag of the method of this name on the class and every class it
	 *     extends, implements or uses, in their files or in stub files
	 */
	private function docCommentsAlong(ClassReflection $class, string $name): array
	{
		$docComments = [];
		$related = [$class, ...$class->getParents(), ...array_values($class->getInterfaces()), ...array_values(
			$class->getTraits(true),
		)];
		foreach ($related as $member) {
			$stubDocComment = $this->files->stubDocComment($member, $name);
			if ($stubDocComment !== null) {
				$docComments[] = $stubDocComment;
			}

			$native = $member->getNativeReflection();
			if (!$native->hasMethod($name)) {
				continue;
			}

			$docComment = $native->getMethod($name)->getDocComment();
			if ($docComment !== false && strpos($docComment, '@orisai-') !== false) {
				$docComments[] = $docComment;
			}
		}

		return $docComments;
	}

	/**
	 * @param list<string> $docComments
	 */
	private static function isWrittenInAny(MethodTag $tag, array $docComments): bool
	{
		foreach ($docComments as $docComment) {
			if ($tag->isWrittenIn($docComment)) {
				return true;
			}
		}

		return false;
	}

	private static function partsTip(MethodTag $tag): string
	{
		$verbs = [TagPart::Output => 'may narrow', TagPart::Input => 'may widen', TagPart::Invariant => 'must keep'];
		$sentences = [];
		foreach ($tag->getParts() as $part) {
			$sentences[] = $verbs[$part->getDirection()] . ' ' . $part->getName();
		}

		return 'A caller holding the overridden method\'s class relies on its tag: an override '
			. implode('; ', $sentences) . '.';
	}

	private function methodOf(ResolvedTag $resolved): string
	{
		return $resolved->getMethod()->getDeclaringClass()->getName() . '::' . $resolved->getMethod()->getName() . '()';
	}

	private static function value(TagDeclaration $declaration): TagValue
	{
		$value = $declaration->getValue();
		if ($value === null) {
			throw new LogicException(
				'Only valid declarations are compared.',
			); // @codeCoverageIgnore getValidInherited() keeps no other
		}

		return $value;
	}

}
