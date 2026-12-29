<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Access\AccessJudge;
use OriPhpstan\Nette\Component\Access\AccessWording;
use OriPhpstan\Nette\Component\Access\Action;
use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\Position;
use OriPhpstan\Nette\Component\Access\Positions;
use OriPhpstan\Nette\Component\Access\ScopeWalk;
use OriPhpstan\Nette\Component\Access\Violation;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;
use function count;
use function sprintf;

/**
 * Form tags reading what is inside a component the renderer of the template only holds.
 *
 * @phpstan-import-type Group from ReferenceJudge
 */
final class FormScopeReads
{

	private bool $enabled;

	private ComponentScopes $scopes;

	private ScopeWalk $walk;

	private AccessJudge $judge;

	private AccessWording $wording;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		bool $enabled,
		ComponentScopes $scopes,
		ScopeWalk $walk,
		AccessJudge $judge,
		AccessWording $wording,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->enabled = $enabled;
		$this->scopes = $scopes;
		$this->walk = $walk;
		$this->judge = $judge;
		$this->wording = $wording;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param array<string, Group> $groups the forms the reference may find open
	 */
	public function error(
		ControlReference $reference,
		array $groups,
		string $file,
		Scope $scope
	): ?IdentifierRuleError
	{
		if (!$this->enabled || $reference->getName() === null) {
			return null;
		}

		$found = null;
		$possibly = false;
		foreach ($groups as $group) {
			$containers = $group['reference']->getContainerPath();
			$names = ComponentPath::split((string) $group['reference']->getName());
			$byName = $group['form']->getValueLine() === null;
			foreach ($group['forms'] as $form) {
				$renderer = $form->getRendererClass();
				$position = $this->positionOf($form, $byName, $renderer, $scope);
				if ($position === null) {
					continue;
				}

				[$position, $shape] = $this->below($position, $form->getShape(), $containers, $renderer);
				if ($containers !== [] && $this->violationAt($position) !== null) {
					// The tag opening the container is reported.
					continue;
				}

				$violation = $this->violationAt($this->below($position, $shape, $names, $renderer)[0]);
				$found ??= $violation;
				$possibly = $possibly || $violation === null;
			}
		}

		if ($found === null) {
			return null;
		}

		return RuleErrorBuilder::message(sprintf(
			'The template reads %s, which does not allow it.',
			AccessWording::place($found->getPath(), $found->getScope()->getDisplayName()),
		))
			->identifier(AccessWording::PREFIX . ($possibly ? 'possiblyOutsideAction' : 'outsideRead'))
			->tip($this->wording->tip($found->getScope(), $found->getActor(), $found->getAction(), $found->getPath()))
			->file($file)
			->line($reference->getLine())
			->build();
	}

	/**
	 * @return Position|null null where the tag opening the form is reported
	 */
	private function positionOf(
		ResolvedForm $form,
		bool $byName,
		string $renderer,
		Scope $scope
	): ?Position
	{
		$names = $byName ? ComponentPath::split($form->getFormName()) : [];
		$class = count($names) < 2 ? null : $this->classOf($renderer);
		if ($class === null) {
			return $this->enter(
				(new Position(null, Position::INSIDE))->down($names[0] ?? null),
				$form->getShape(),
				$renderer,
			);
		}

		$position = $this->walk->below(new Position($class, Position::INSIDE), $names, $scope, $class);

		return $this->violationAt($position) === null ? $position : null;
	}

	/**
	 * @param list<string> $path
	 * @return array{Position, FormShape|null} the component of the path and its shape where it is a known container
	 */
	private function below(
		Position $position,
		?FormShape $shape,
		array $path,
		string $renderer
	): array
	{
		foreach ($path as $name) {
			$position = $position->down($name === ComponentNameSyntax::DYNAMIC_SEGMENT ? null : $name);
			$shape = $shape === null ? null : $shape->getContainers()[$name] ?? null;
			if ($shape !== null) {
				$position = $this->enter($position, $shape, $renderer);
			}
		}

		return [$position, $shape];
	}

	private function violationAt(Position $position): ?Violation
	{
		return $this->judge->violation($position, $position->getPath() === [] ? null : Action::READ);
	}

	private function enter(Position $position, FormShape $shape, string $renderer): Position
	{
		$class = $shape->getClassName() === null ? null : $this->classOf($shape->getClassName());

		return $class !== null && $this->scopes->isScope($class)
			? $position->enter($class, Positions::isInside($this->classOf($renderer), $class))
			: $position;
	}

	private function classOf(string $name): ?ClassReflection
	{
		return $this->reflectionProvider->hasClass($name) ? $this->reflectionProvider->getClass($name) : null;
	}

}
