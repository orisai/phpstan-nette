<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use LogicException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_values;
use function implode;
use function sprintf;
use function strpos;
use function trim;

/**
 * Reports a tag of an override or a subclass incompatible with a tag of what it overrides or extends, and an override
 * or a subclass without the tag inheriting tags that disagree.
 *
 * @implements MultipleNodeTypesRule<Node>
 */
final class TagOverrideRule implements MultipleNodeTypesRule
{

	/** @var list<MethodTags> */
	private array $areas;

	/** @var list<ClassTags> */
	private array $classAreas;

	/** @var list<MethodTag>|null */
	private ?array $tags = null;

	/** @var list<ClassTag>|null */
	private ?array $classTags = null;

	private TagFiles $files;

	/**
	 * @param list<MethodTags> $areas
	 * @param list<ClassTags> $classAreas
	 */
	public function __construct(array $areas, TagFiles $files, array $classAreas = [])
	{
		$this->areas = $areas;
		$this->files = $files;
		$this->classAreas = $classAreas;
	}

	public function getNodeType(): string
	{
		return Node::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [InClassNode::class, InClassMethodNode::class];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if ($node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return $this->processClass($node->getClassReflection());
		}

		if (!$node instanceof InClassMethodNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return []; // @codeCoverageIgnore PHPStan dispatches only the node types getNodeTypes() lists
		}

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

			foreach ($this->checkUntagged($tag, $resolved, $method) as $error) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function processClass(ClassReflection $class): array
	{
		$tags = $this->enabledClassTags();
		if ($tags === [] || !$this->files->mayWrite($class, '@orisai-')) {
			return [];
		}

		$docComments = [];
		foreach ([$class, ...$class->getParents(), ...array_values($class->getInterfaces())] as $member) {
			$phpDoc = $member->getResolvedPhpDoc();
			if ($phpDoc !== null && strpos($phpDoc->getPhpDocString(), '@orisai-') !== false) {
				$docComments[] = $phpDoc->getPhpDocString();
			}
		}

		$errors = [];
		foreach ($tags as $tag) {
			if (!self::isWrittenInAny($tag, $docComments)) {
				continue;
			}

			foreach ($this->check($tag, InheritedTags::resolveClass($tag, $class)) as $error) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	/**
	 * @return list<ClassTag>
	 */
	private function enabledClassTags(): array
	{
		if ($this->classTags !== null) {
			return $this->classTags;
		}

		$tags = [];
		foreach ($this->classAreas as $area) {
			if ($area->isEnabled()) {
				foreach ($area->getClassTags() as $tag) {
					$tags[] = $tag;
				}
			}
		}

		return $this->classTags = $tags;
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
	 * @param MethodTag|ClassTag $tag
	 * @return list<IdentifierRuleError>
	 */
	private function check(Tag $tag, ResolvedTag $resolved): array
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
							$resolved->describe(),
							$tag->getName(),
							self::value($first)->describe(),
							$first->describe(),
							$tag->getName(),
							self::value($other)->describe(),
							$other->describe(),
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
			$reason = $tag instanceof ClassTag
				? $tag->incompatibility($ownValue, self::value($overridden), $resolved->getClass())
				: $tag->incompatibility($ownValue, self::value($overridden));
			if ($reason === null) {
				continue;
			}

			$errors[] = self::incompatible($tag, $own, $overridden, $reason);
		}

		if (!$tag instanceof BoundedClassTag) {
			return $errors;
		}

		foreach (InheritedTags::boundsAbove($tag, $resolved) as $bounding) {
			$reason = $tag->outsideBound($ownValue, self::value($bounding));
			if ($reason !== null) {
				$errors[] = self::incompatible($tag, $own, $bounding, $reason);
			}
		}

		return $errors;
	}

	private static function incompatible(
		Tag $tag,
		TagDeclaration $own,
		TagDeclaration $overridden,
		string $reason
	): IdentifierRuleError
	{
		$on = $own->getMethod() === null ? 'on' : 'of';

		return RuleErrorBuilder::message(sprintf(
			'%s %s %s %s is incompatible with %s %s %s %s: %s.',
			$tag->getName(),
			self::value($own)->describe(),
			$on,
			$own->describe(),
			$tag->getName(),
			self::value($overridden)->describe(),
			$on,
			$overridden->describe(),
			$reason,
		))
			->identifier($tag->getIdentifierPrefix() . '.incompatibleTagOverride')
			->tip(self::partsTip($tag, $own->getMethod() === null))
			->build();
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function checkUntagged(MethodTag $tag, ResolvedTag $resolved, MethodReflection $method): array
	{
		$effective = $resolved->getEffective();
		$value = $effective === null ? null : $effective->getValue();
		if ($effective === null || $value === null) {
			return [];
		}

		$origin = $resolved->getOwn() === null
			? $resolved->describe() . ' (inherited from ' . $effective->describe() . ')'
			: $effective->describe();
		$errors = [];
		foreach (InheritedTags::untaggedOverridden($tag, $method) as $overridden) {
			$reason = $tag->untaggedIncompatibility($value, $method, $overridden);
			if ($reason === null) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				'%s of %s is incompatible with %s::%s(), which declares no %s: %s.',
				trim($tag->getName() . ' ' . $value->describe()),
				$origin,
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
	private static function isWrittenInAny(Tag $tag, array $docComments): bool
	{
		foreach ($docComments as $docComment) {
			if ($tag->isWrittenIn($docComment)) {
				return true;
			}
		}

		return false;
	}

	private static function partsTip(Tag $tag, bool $ofClass): string
	{
		$verbs = [TagPart::Output => 'may narrow', TagPart::Input => 'may widen', TagPart::Invariant => 'must keep'];
		$sentences = [];
		foreach ($tag->getParts() as $part) {
			$sentences[] = $verbs[$part->getDirection()] . ' ' . $part->getName();
		}

		return $ofClass
			? 'A caller holding the class a subclass extends relies on its tag: a subclass '
				. implode('; ', $sentences) . '.'
			: 'A caller holding the overridden method\'s class relies on its tag: an override '
				. implode('; ', $sentences) . '.';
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
