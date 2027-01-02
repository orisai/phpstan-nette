<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\Tag\TagChecks;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Trace\Support\PackageTag;
use OriPhpstan\Trace\Support\TagDefinition;
use OriPhpstan\Trace\Support\TagViolation;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use function array_slice;
use function count;
use function implode;
use function in_array;
use function sprintf;

/**
 * The tags saying what of a component is open to the code around it.
 */
final class ComponentTagChecks implements TagChecks
{

	private const OnComponent = 'it is read on a component class or interface';

	private const Prefix = 'orisai.nette.component.';

	private bool $enabled;

	private ReflectionProvider $reflectionProvider;

	private ComponentScopes $scopes;

	private ComponentChildren $children;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ReflectionProvider $reflectionProvider,
		ComponentScopes $scopes,
		ComponentChildren $children
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reflectionProvider = $reflectionProvider;
		$this->scopes = $scopes;
		$this->children = $children;
	}

	public function getTags(): array
	{
		return [
			new TagDefinition(
				GenericTag::Name,
				PackageTag::OnClass,
				PackageTag::NotInherited,
				self::OnComponent,
				'orisai.nette.component',
				false,
				$this->enabled,
			),
			new TagDefinition(
				ScopeTag::Name,
				PackageTag::OnClass,
				PackageTag::AddsUp,
				self::OnComponent,
				'orisai.nette.component',
				true,
				$this->enabled,
			),
		];
	}

	public function classMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		?Scope $scope
	): ?string
	{
		if (!$class->is(IComponent::class)) {
			return $class->getDisplayName() . ' is no ' . IComponent::class;
		}

		if (ComponentScopes::isNettes($class)) {
			return $class->getDisplayName() . ' is a class of Nette, whose inside is open already';
		}

		return $class->isInterface() || $class->is(IContainer::class)
			? null
			: $class->getDisplayName() . ' holds no other component';
	}

	public function methodMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method
	): ?string
	{
		return null; // @codeCoverageIgnore no tag of the area is read on a method
	}

	public function classViolations(string $tag, string $docComment, ClassReflection $class, bool $inStub): array
	{
		if ($tag === GenericTag::Name) {
			return $this->ofGeneric($docComment);
		}

		$violations = [];
		$lines = [];
		foreach (TagOperands::all(ScopeTag::Name, $docComment) as $operands) {
			$invalid = ScopeTag::violation($operands);
			if ($invalid !== null) {
				$violations[] = new TagViolation(
					self::Prefix . 'invalidTag',
					sprintf('%s is not valid, %s.', self::written($operands), $invalid),
				);

				continue;
			}

			$line = ScopeTag::line($operands, ComponentScopes::namesOf($class));
			$violations = [
				...$violations,
				...$this->ofClassName($operands, $line),
				...self::ofLists($operands, $line),
				...$this->ofPath($operands, $line, $class),
			];
			$lines[] = [$operands, $line];
		}

		return [...$violations, ...self::ofCoveredLines($lines), ...$this->ofInheritedLines($lines, $class)];
	}

	/**
	 * The lines of the docblock nothing else is reported of, each with its operands.
	 *
	 * @return list<array{string, ScopeLine}>
	 */
	public function linesInEffect(string $docComment, ClassReflection $class): array
	{
		if (!$this->scopes->isScope($class)) {
			return [];
		}

		$lines = [];
		foreach (ScopeTag::validOperands($docComment) as $operands) {
			$lines[] = [$operands, ScopeTag::line($operands, ComponentScopes::namesOf($class))];
		}

		$inEffect = [];
		$redundant = self::ofCoveredLines($lines) + $this->ofInheritedLines($lines, $class);
		foreach ($lines as $index => [$operands, $line]) {
			if (
				!isset($redundant[$index])
				&& $this->ofClassName($operands, $line) === []
				&& self::ofLists($operands, $line) === []
				&& $this->ofPath($operands, $line, $class) === []
			) {
				$inEffect[] = [$operands, $line];
			}
		}

		return $inEffect;
	}

	public function methodViolations(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method,
		bool $inStub
	): array
	{
		return []; // @codeCoverageIgnore no tag of the area is read on a method
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofGeneric(string $docComment): array
	{
		$operands = (string) TagOperands::first(GenericTag::Name, $docComment);
		$violations = $operands === ''
			? []
			: [
				new TagViolation(
					self::Prefix . 'invalidTag',
					sprintf("%s takes no operands, '%s' is written.", GenericTag::Name, $operands),
				),
			];
		if (TagOperands::all(ScopeTag::Name, $docComment) !== []) {
			$violations[] = self::redundant(
				ScopeTag::Name,
				'the class is ' . GenericTag::Name . ', which allows every action',
			);
		}

		return $violations;
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofClassName(string $operands, ScopeLine $line): array
	{
		$class = $line->getClass();
		if ($class === null) {
			return [];
		}

		if (!$this->reflectionProvider->hasClass($class)) {
			$reason = 'class ' . $class . ' does not exist';
		} elseif (!$this->reflectionProvider->getClass($class)->is(IComponent::class)) {
			$reason = $class . ' is no ' . IComponent::class;
		} else {
			return [];
		}

		return [
			new TagViolation(
				self::Prefix . 'invalidTagClass',
				sprintf('%s allows no component to be added, %s.', self::written($operands), $reason),
			),
		];
	}

	/**
	 * @return list<TagViolation>
	 */
	private static function ofLists(string $operands, ScopeLine $line): array
	{
		$violations = [];
		foreach ([[Actor::ANYONE, $line->getActors()], [Action::ANY, $line->getActions()]] as [$all, $names]) {
			if (count($names) > 1 && in_array($all, $names, true)) {
				$violations[] = self::redundant(self::written($operands), sprintf("'%s' includes the others", $all));
			}
		}

		return $violations;
	}

	/**
	 * @param list<array{string, ScopeLine}> $lines
	 * @return array<int, TagViolation> by line
	 */
	private function ofInheritedLines(array $lines, ClassReflection $class): array
	{
		$violations = [];
		$inherited = $this->scopes->inheritedLinesOf($class);
		foreach ($lines as $index => [$operands, $line]) {
			foreach ($inherited as $other) {
				if ($line->isCoveredBy($other)) {
					$violations[$index] = self::redundant(
						self::written($operands),
						'a parent class or an interface allows it already',
					);

					break;
				}
			}
		}

		return $violations;
	}

	/**
	 * @param list<array{string, ScopeLine}> $lines
	 * @return array<int, TagViolation> by line
	 */
	private static function ofCoveredLines(array $lines): array
	{
		$violations = [];
		foreach ($lines as $index => [$operands, $line]) {
			foreach ($lines as $otherIndex => [$otherOperands, $other]) {
				if (
					$index !== $otherIndex
					&& $line->isCoveredBy($other)
					&& ($index > $otherIndex || !$other->isCoveredBy($line))
				) {
					$violations[$index] = self::redundant(
						self::written($operands),
						sprintf("'%s' allows it already", $otherOperands),
					);

					break;
				}
			}
		}

		return $violations;
	}

	/**
	 * @return list<TagViolation>
	 */
	private function ofPath(string $operands, ScopeLine $line, ClassReflection $class): array
	{
		$path = $line->getPath();
		for ($length = 1; $length < count($path); $length++) {
			$inner = $this->scopeAt($class, array_slice($path, 0, $length));
			if ($inner !== null) {
				return [
					new TagViolation(
						self::Prefix . 'unknownTagPath',
						sprintf(
							"%s has no effect, '%s' is a %s, which says itself what it allows.",
							self::written($operands),
							implode('-', array_slice($path, 0, $length)),
							$inner->getDisplayName(),
						),
						sprintf('Write the tag on %s.', $inner->getDisplayName()),
					),
				];
			}
		}

		return [];
	}

	/**
	 * The class of the component at the path where every class it may be is a scope.
	 *
	 * @param list<string> $path
	 */
	private function scopeAt(ClassReflection $class, array $path): ?ClassReflection
	{
		$answer = $class->isInterface() ? null : $this->children->childOf($class->getName(), implode('-', $path));
		$scope = null;
		foreach ($answer === null ? [] : $answer->getClasses() as $name) {
			$scope = $this->reflectionProvider->hasClass($name) ? $this->reflectionProvider->getClass($name) : null;
			if ($scope === null || !$this->scopes->isScope($scope)) {
				return null;
			}
		}

		return $scope;
	}

	private static function written(string $operands): string
	{
		return $operands === '' ? ScopeTag::Name : ScopeTag::Name . ' ' . $operands;
	}

	private static function redundant(string $tag, string $reason): TagViolation
	{
		return new TagViolation(self::Prefix . 'redundantTag', sprintf('%s is redundant, %s.', $tag, $reason));
	}

}
