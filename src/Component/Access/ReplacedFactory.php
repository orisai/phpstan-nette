<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function explode;
use function implode;
use function sprintf;

/**
 * A factory creating a component of its own in place of the one a parent class's factory of the name creates.
 */
final class ReplacedFactory
{

	private ComponentScopes $scopes;

	private ScopeUses $uses;

	private string $name;

	private ClassReflection $class;

	private ClassReflection $parent;

	private ClassReflection $definer;

	private bool $firstParty;

	private int $line;

	/**
	 * @param ClassReflection $definer the class above declaring the factory replaced
	 * @param bool $firstParty whether that class is the project's to edit
	 */
	public function __construct(
		ComponentScopes $scopes,
		ScopeUses $uses,
		string $name,
		ClassReflection $class,
		ClassReflection $parent,
		ClassReflection $definer,
		bool $firstParty,
		int $line
	)
	{
		$this->scopes = $scopes;
		$this->uses = $uses;
		$this->name = $name;
		$this->class = $class;
		$this->parent = $parent;
		$this->definer = $definer;
		$this->firstParty = $firstParty;
		$this->line = $line;
	}

	/**
	 * The name of the component.
	 */
	public function getName(): string
	{
		return $this->name;
	}

	public function getClass(): ClassReflection
	{
		return $this->class;
	}

	public function getDefiner(): ClassReflection
	{
		return $this->definer;
	}

	/**
	 * Whether the parent class allows its component to be replaced so, asked where the replacement does it.
	 *
	 * @param Action::REMOVE|Action::CHANGE $action
	 */
	public function allows(string $action, string $path): bool
	{
		$names = explode('-', $path);

		$this->uses->note($this->parent, Actor::SUBCLASS, $action, $names);
		if ($this->scopes->allows($this->parent, Actor::SUBCLASS, $action, $names)) {
			return true;
		}

		if ($action === Action::REMOVE) {
			return false;
		}

		$this->uses->note($this->parent, Actor::SUBCLASS, Action::REMOVE, $names);

		return $this->scopes->allows($this->parent, Actor::SUBCLASS, Action::REMOVE, $names);
	}

	/**
	 * @param non-empty-list<string> $paths what the component lacks
	 */
	public function lacks(array $paths): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			"The component '%s' of %s lacks '%s', which the one of its parent class %s has.",
			$this->name,
			$this->class->getDisplayName(),
			implode("', '", $paths),
			$this->definer->getDisplayName(),
		))
			->identifier('orisai.nette.component.subclassRemove')
			->tip($this->tip(Action::REMOVE, $paths[0]))
			->line($this->line)
			->build();
	}

	/**
	 * @param string $what what is said of both, '' for the class ('of the value ')
	 */
	public function changes(string $path, string $what, string $given, string $expected): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			"The component '%s' of %s is %s%s, the one of its parent class %s is %s.",
			$path,
			$this->class->getDisplayName(),
			$what,
			$given,
			$this->definer->getDisplayName(),
			$expected,
		))
			->identifier('orisai.nette.component.subclassChange')
			->tip($this->tip(Action::CHANGE, $path))
			->line($this->line)
			->build();
	}

	private function tip(string $action, string $path): string
	{
		return sprintf(
			$this->firstParty
				? 'Code of %s relies on it. Keep it, or allow it there by %s subclass %s %s.'
				: 'Code of %s relies on it. Keep it, or allow it there by %s subclass %s %s in a PHPStan stub file.',
			$this->definer->getDisplayName(),
			ScopeTag::Name,
			$action,
			$path,
		);
	}

}
