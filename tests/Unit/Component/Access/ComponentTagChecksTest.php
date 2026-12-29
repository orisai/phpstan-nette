<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\ComponentTagChecks;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Support\Tag\TagCheck;
use OriPhpstan\Nette\Support\Tag\TagCheckRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<TagCheckRule>
 */
final class ComponentTagChecksTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\Tags\\';

	private const Scope = '@orisai-nette-component-scope';

	private const Generic = '@orisai-nette-component-generic';

	private bool $enabled = true;

	protected function getRule(): Rule
	{
		$children = self::getContainer()->getService('orisai.nette.component.children');
		assert($children instanceof ComponentChildren);

		return new TagCheckRule(new TagCheck([
			new ComponentTagChecks(
				TestGuard::of(self::getContainer()),
				$this->enabled,
				self::createReflectionProvider(),
				new ComponentScopes(),
				$children,
			),
		]));
	}

	/**
	 * @param non-empty-list<string> $classes
	 * @return list<string>
	 */
	private static function files(array $classes): array
	{
		return array_map(
			static fn (string $class): string => dirname(
				__DIR__,
				3,
			) . '/Doubles/Component/Access/Tags/' . $class . '.php',
			$classes,
		);
	}

	public function testValidTagsAreNotReported(): void
	{
		$this->analyse(self::files(['ValidControl', 'InnerControl', 'ProjectForm', 'OpenComponent']), []);
	}

	public function testATagIsReadOnAClassHoldingComponents(): void
	{
		$this->analyse(self::files(['NoComponent']), [
			[self::Scope . ' has no effect: ' . self::NS . 'NoComponent is no Nette\ComponentModel\IComponent.', 8],
			[self::Generic . ' has no effect: it is read on a component class or interface.', 14],
		]);
		$this->analyse(self::files(['LeafInput']), [
			[self::Generic . ' has no effect: ' . self::NS . 'LeafInput holds no other component.', 10],
		]);
	}

	public function testOperandsThatDoNotParse(): void
	{
		$syntax = 'it must be <actor>[|<actor>...] <action>[|<action>...] [<path> [<class>]].';
		$errors = [];
		foreach (
			[
				'' => $syntax,
				' parent' => $syntax,
				' owner read' => "'owner' is no actor, one of parent, subclass, anyone.",
				' parent look' => "'look' is no action, one of add, remove, change, write, read, handle, any.",
				' parent|parent read' => "the actor 'parent' is written twice.",
				' parent read|read' => "the action 'read' is written twice.",
				' parent read | write' => 'names are joined by | without spaces.',
				' parent read form.email' => "'form.email' is no path of component names joined by -.",
				' parent read form Nette\Forms\Form' => 'a class goes with the action add only.',
				' parent add form 1x' => "'1x' is no class name.",
				' parent add form Nette\Forms\Form more' => $syntax,
			] as $operands => $reason
		) {
			$errors[] = [self::Scope . $operands . ' is not valid, ' . $reason, 20];
		}

		$this->analyse(self::files(['InvalidControl']), $errors);
		$this->analyse(self::files(['GenericWithOperandsForm']), [
			[self::Generic . " takes no operands, 'form' is written.", 10],
		]);
	}

	public function testTheClassToAddIsAComponent(): void
	{
		$this->analyse(self::files(['InvalidClassControl']), [
			[
				self::Scope . ' parent add form MissingForm allows no component to be added, class ' . self::NS
					. 'MissingForm does not exist.',
				11,
			],
			[
				self::Scope . ' anyone add other NoComponent allows no component to be added, ' . self::NS
					. 'NoComponent is no Nette\ComponentModel\IComponent.',
				11,
			],
		]);
	}

	public function testATagAnotherOneCovers(): void
	{
		$this->analyse(self::files(['RedundantControl']), [
			[self::Scope . " anyone|parent write is redundant, 'anyone' includes the others.", 18],
			[self::Scope . " subclass any|read is redundant, 'any' includes the others.", 18],
			[self::Scope . " parent write form is redundant, 'anyone|parent write' allows it already.", 18],
			[self::Scope . " parent read|handle is redundant, 'parent read|handle' allows it already.", 18],
			[self::Scope . " parent add note Controls\\TextInput is redundant, 'parent add' allows it already.", 18],
		]);
		$this->analyse(self::files(['GenericAndScopedForm']), [
			[self::Scope . ' is redundant, the class is ' . self::Generic . ', which allows every action.', 11],
		]);
	}

	public function testATagAParentClassHasAlready(): void
	{
		$this->analyse(self::files(['InheritingControl']), [
			[self::Scope . ' parent write form is redundant, a parent class or an interface allows it already.', 11],
		]);
	}

	public function testAPathLeadingIntoAnotherScope(): void
	{
		$inner = self::NS . 'InnerControl';
		$this->analyse(self::files(['InnerPathControl']), [
			[
				self::Scope . " parent write inner-form has no effect, 'inner' is a $inner, which says itself what it allows.",
				11,
				"Write the tag on $inner.",
			],
		]);
	}

	public function testNothingIsReportedWithTheAreaOff(): void
	{
		$this->enabled = false;
		$this->analyse(self::files(['InvalidControl', 'NoComponent', 'RedundantControl']), []);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/extension.neon'];
	}

}
