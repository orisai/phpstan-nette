<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\Access\Action;
use OriPhpstan\Nette\Component\Access\Actor;
use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\ScopeTag;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\AnyChildControl;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\ClosedControl;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\GenericChildForm;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\GenericForm;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\LinesChildControl;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\LinesControl;
use Tests\OriPhpstan\Nette\Doubles\Component\Access\PlainInput;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function implode;

final class ComponentScopesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const ACTIONS = [
		Action::ADD,
		Action::REMOVE,
		Action::CHANGE,
		Action::WRITE,
		Action::READ,
		Action::HANDLE,
	];

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/extension.neon'];
	}

	/**
	 * @param class-string $class
	 * @param Actor::* $actor
	 * @param Action::* $action
	 * @param list<string|null> $path
	 * @param class-string|null $added
	 */
	private static function allows(
		string $class,
		string $actor,
		string $action,
		array $path,
		?string $added = null
	): bool
	{
		$provider = self::createReflectionProvider();

		return (new ComponentScopes())->allows(
			$provider->getClass($class),
			$actor,
			$action,
			$path,
			$added === null ? null : $provider->getClass($added),
		);
	}

	public function testAContainerClassIsAScopeUnlessNettesOrMarkedGeneric(): void
	{
		$scopes = new ComponentScopes();
		$provider = self::createReflectionProvider();
		foreach ([ClosedControl::class, GenericChildForm::class] as $class) {
			self::assertTrue($scopes->isScope($provider->getClass($class)), $class);
		}

		foreach (
			[
				Control::class,
				Form::class,
				Container::class,
				TextInput::class,
				PlainInput::class,
				GenericForm::class,
				self::class,
			] as $class
		) {
			self::assertFalse($scopes->isScope($provider->getClass($class)), $class);
		}
	}

	public function testAClassWithoutTagsAllowsNothing(): void
	{
		foreach (self::ACTIONS as $action) {
			self::assertFalse(self::allows(ClosedControl::class, Actor::PARENT, $action, ['form']));
		}
	}

	public function testAnyIsEveryActionAndASubclassStaysOpen(): void
	{
		foreach (self::ACTIONS as $action) {
			self::assertTrue(self::allows(AnyChildControl::class, Actor::PARENT, $action, []), $action);
			self::assertTrue(self::allows(AnyChildControl::class, Actor::PARENT, $action, ['form', null]), $action);
			self::assertFalse(self::allows(AnyChildControl::class, Actor::ANYONE, $action, ['form']), $action);
			self::assertFalse(self::allows(AnyChildControl::class, Actor::SUBCLASS, $action, ['form']), $action);
		}
	}

	public function testTheLinesOfAParentClassAndAnInterfaceAddUp(): void
	{
		self::assertTrue(self::allows(LinesChildControl::class, Actor::PARENT, Action::WRITE, ['form', 'note']));
		self::assertFalse(self::allows(LinesChildControl::class, Actor::PARENT, Action::WRITE, ['other']));
		self::assertFalse(self::allows(LinesChildControl::class, Actor::PARENT, Action::WRITE, [null]));
		self::assertFalse(self::allows(LinesChildControl::class, Actor::PARENT, Action::WRITE, []));
		self::assertTrue(self::allows(LinesChildControl::class, Actor::PARENT, Action::READ, ['form']));
		self::assertTrue(self::allows(LinesChildControl::class, Actor::SUBCLASS, Action::REMOVE, ['form', 'note']));
		self::assertTrue(self::allows(LinesChildControl::class, Actor::SUBCLASS, Action::CHANGE, ['form', 'note']));
		self::assertFalse(self::allows(LinesChildControl::class, Actor::PARENT, Action::REMOVE, ['form', 'note']));
		self::assertFalse(self::allows(LinesControl::class, Actor::PARENT, Action::READ, ['form']));
	}

	public function testAnAddOfAnotherClassThanTheLineNamesIsNotAllowed(): void
	{
		$path = ['form', 'note'];
		self::assertTrue(self::allows(LinesChildControl::class, Actor::PARENT, Action::ADD, $path));
		self::assertTrue(self::allows(LinesChildControl::class, Actor::PARENT, Action::ADD, $path, PlainInput::class));
		self::assertFalse(self::allows(LinesChildControl::class, Actor::PARENT, Action::ADD, $path, Button::class));
	}

	public function testEachCombinationOfActorsAndActionsParses(): void
	{
		$actorLists = [['parent'], ['subclass'], ['parent', 'subclass'], ['anyone']];
		$actions = ['add', 'remove', 'change', 'write', 'read', 'handle'];
		for ($bits = 1; $bits < 64; $bits++) {
			$list = [];
			foreach ($actions as $bit => $action) {
				if (($bits & 1 << $bit) !== 0) {
					$list[] = $action;
				}
			}

			foreach ($actorLists as $actors) {
				$operands = implode('|', $actors) . ' ' . implode('|', $list) . ' form-note';
				self::assertNull(ScopeTag::violation($operands), $operands);
				$line = ScopeTag::line($operands, null);
				self::assertSame([$actors, $list, ['form', 'note'], null], [
					$line->getActors(),
					$line->getActions(),
					$line->getPath(),
					$line->getClass(),
				]);
			}
		}
	}

}
