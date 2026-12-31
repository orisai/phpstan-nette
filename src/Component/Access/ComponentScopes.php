<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use PHPStan\Analyser\NameScope;
use PHPStan\Reflection\ClassReflection;
use function strncmp;

/**
 * Which component classes are scopes, closed to the code around them, and what each allows by its own and inherited
 * tags.
 */
final class ComponentScopes
{

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	/** The rows are what the code holding the replicator puts in them. */
	private const REPLICATOR = 'Kdyby\Replicator\Container';

	/** @var array<string, bool> by class */
	private array $scopes = [];

	/** @var array<string, list<ScopeLine>> by class */
	private array $lines = [];

	/** @var array<string, array<string, array{string, string, ScopeLine}>> by class */
	private array $written = [];

	/**
	 * Whether what is inside a component of the class is its own.
	 */
	public function isScope(ClassReflection $class): bool
	{
		$parent = $class->isAnonymous() ? $class->getParentClass() : null;

		return $this->scopes[$class->getName()] ??= $class->is(IContainer::class)
			&& !$this->isGiven($class)
			// An anonymous class of a Nette one is a part of the code writing it.
			&& ($parent === null || $this->isScope($parent));
	}

	/**
	 * Whether the scope declares the method itself, so that it offers it to the code around; one of Nette's or of a
	 * generic class acts on what is inside.
	 */
	public function offersMethod(ClassReflection $class, string $method): bool
	{
		return $this->isScope($class)
			&& $class->hasNativeMethod($method)
			&& !$this->isGiven($class->getNativeMethod($method)->getDeclaringClass());
	}

	/**
	 * The same of a property. The events of Nette's controls and presenters say what happens to the component and not
	 * inside it.
	 */
	public function offersProperty(ClassReflection $class, string $property): bool
	{
		if (!$this->isScope($class)) {
			return false;
		}

		if (MemberActions::isEvent($property) && !$class->is(self::FORMS_CONTAINER)) {
			return true;
		}

		return $class->hasNativeProperty($property)
			&& !$this->isGiven($class->getNativeProperty($property)->getDeclaringClass());
	}

	/**
	 * @param list<string|null> $path the names from the class down, null for one the analysis does not know
	 * @param Actor::* $actor
	 * @param Action::* $action
	 * @param ClassReflection|null $added the class of the component added, null where it is not known
	 */
	public function allows(
		ClassReflection $class,
		string $actor,
		string $action,
		array $path,
		?ClassReflection $added = null
	): bool
	{
		foreach ($this->linesOf($class) as $line) {
			$named = $line->getClass();
			if (
				$line->isFor($actor)
				&& $line->allows($action)
				&& $line->covers($path)
				&& ($action !== Action::ADD || $named === null || $added === null || $added->is($named))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The lines of the class, its parent classes and its interfaces: a class below one that allows an action allows it
	 * too.
	 *
	 * @return list<ScopeLine>
	 */
	public function linesOf(ClassReflection $class): array
	{
		$name = $class->getName();
		if (isset($this->lines[$name])) {
			return $this->lines[$name];
		}

		$lines = [];
		foreach ($this->writtenLinesOf($class) as [, , $line]) {
			$lines[] = $line;
		}

		return $this->lines[$name] = $lines;
	}

	/**
	 * The same lines as they are written.
	 *
	 * @return array<string, array{string, string, ScopeLine}> each with the class declaring it and its operands
	 */
	public function writtenLinesOf(ClassReflection $class): array
	{
		$name = $class->getName();
		if (isset($this->written[$name])) {
			return $this->written[$name];
		}

		$lines = [];
		$operandsOf = self::isNettes($class) ? [] : ScopeTag::validOperands(self::docCommentOf($class));
		foreach ($operandsOf as $operands) {
			$lines[$name . ' ' . $operands] = [$name, $operands, ScopeTag::line($operands, self::namesOf($class))];
		}

		$parent = $class->getParentClass();
		$lines += $parent === null ? [] : $this->writtenLinesOf($parent);
		foreach ($class->getImmediateInterfaces() as $interface) {
			$lines += $this->writtenLinesOf($interface);
		}

		return $this->written[$name] = $lines;
	}

	/**
	 * The lines of the parent classes and the interfaces of the class.
	 *
	 * @return list<ScopeLine>
	 */
	public function inheritedLinesOf(ClassReflection $class): array
	{
		$parent = $class->getParentClass();
		$lines = $parent === null ? [] : $this->linesOf($parent);
		foreach ($class->getImmediateInterfaces() as $interface) {
			$lines = [...$lines, ...$this->linesOf($interface)];
		}

		return $lines;
	}

	private function isGiven(ClassReflection $class): bool
	{
		return self::isNettes($class)
			|| $class->getName() === self::REPLICATOR
			|| self::isGeneric($class);
	}

	public static function isNettes(ClassReflection $class): bool
	{
		return strncmp($class->getName(), 'Nette\\', 6) === 0;
	}

	private static function isGeneric(ClassReflection $class): bool
	{
		return TagOperands::first(GenericTag::Name, self::docCommentOf($class)) !== null;
	}

	/**
	 * What the names of classes in the docblock of the class are relative to.
	 */
	public static function namesOf(ClassReflection $class): ?NameScope
	{
		$phpDoc = $class->getResolvedPhpDoc();

		return $phpDoc === null ? null : $phpDoc->getNullableNameScope();
	}

	private static function docCommentOf(ClassReflection $class): string
	{
		$phpDoc = $class->getResolvedPhpDoc();

		return $phpDoc === null ? '' : $phpDoc->getPhpDocString();
	}

}
