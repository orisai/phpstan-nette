<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\ConditionalReadControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\DeclaringReadControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\ExtendedControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\ExtendingControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\HoldingControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\InheritedReadControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\InnerControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\NestedReadControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\OwnReadControl;
use function array_map;
use function array_values;
use function assert;
use function basename;
use function in_array;
use function natsort;
use function preg_replace;
use function sprintf;

/**
 * A read through an override of the component model's is reported as not checked where the tree does not hold the child.
 *
 * @extends RuleTestCase<JudgedRule>
 */
final class OverriddenReadsTest extends RuleTestCase
{

	use VersionGroupGate;

	private const OPAQUE = 'orisai.nette.component.childReadOpaque';

	private const TIP = 'The component tree holds no such child for certain, and the override may give one.'
		. " getComponent('%s') does not run it and is checked; ignore the identifier where the override gives the child.";

	private const NESTED_TIP = 'The component the tree holds there has no such child for certain, and the override may give'
		. ' another component. Read the container by getComponent(), which does not run the override, declare the class the'
		. ' override returns, or ignore the identifier where it gives the child.';

	public function testAReadThroughAnOverrideTheTreeDoesNotAnswerIsNotChecked(): void
	{
		$own = OwnReadControl::class;
		$inherited = InheritedReadControl::class;
		self::assertSame([
			self::opaque('InheritedReadControl.php:10', 'nope', $inherited),
			self::opaque('InheritedReadControl.php:11', 'later', $inherited),
			self::opaque('OverriddenReader.php:17', 'nope', $inherited),
			self::opaque('OverriddenReader.php:18', 'nope', $inherited . '|' . InnerControl::class),
			"OverriddenReader.php:20 orisai.nette.component.constantExistenceCheck Component 'nope' in isset() never exists on"
				. " $inherited. | No path holds it here, and no factory creates it.",
			self::opaque('OverriddenReader.php:38', 'nope', 'AnonymousClass', 'AnonymousClass'),
			self::opaque('OverriddenReader.php:44', 'nope', $inherited),
			self::opaque('OwnReadControl.php:35', 'nope', $own),
			self::opaque('OwnReadControl.php:36', 'nope', $own),
			"OwnReadControl.php:37 orisai.nette.component.noSuchComponent Component 'nope' does not exist on $own. | No path"
				. " holds it here, and $own declares no createComponentNope().",
			self::opaque('OwnReadControl.php:38', 'a b', $own),
			"OwnReadControl.php:45 orisai.nette.component.constantExistenceCheck Component 'nope' in isset() never exists on"
				. " $own. | No path holds it here, and no factory creates it.",
			self::opaque('OwnReadControl.php:60', 'sometimes', $own),
			self::opaque('OwnReadControl.php:67', 'nope', $own),
		], $this->findings([
			'OwnReadControl.php',
			'InheritedReadControl.php',
			'InnerControl.php',
			'OverriddenReader.php',
		]));
	}

	private static function missing(string $at, string $owner): string
	{
		return "$at orisai.nette.component.noSuchComponent Component 'nope' does not exist on $owner. | No path holds it here,"
			. " and $owner declares no createComponentNope().";
	}

	private static function nested(
		string $at,
		string $owner,
		string $name = 'nope',
		string $overriding = NestedReadControl::class
	): string
	{
		return sprintf(
			"%s %s Component '%s' of %s is read from a component given by %s::offsetGet(), which overrides the component"
				. " model's: the read is not checked. | %s",
			$at,
			self::OPAQUE,
			$name,
			$owner,
			$overriding,
			self::NESTED_TIP,
		);
	}

	private static function opaque(
		string $at,
		string $name,
		string $owner,
		string $overriding = OwnReadControl::class
	): string
	{
		return sprintf(
			"%s %s Component '%s' of %s is read through %s::offsetGet(), which overrides the component model's: the read is"
				. ' not checked. | ' . self::TIP,
			$at,
			self::OPAQUE,
			$name,
			$owner,
			$overriding,
			$name,
		);
	}

	public function testAReadFromAComponentAnOverrideGaveIsNotCheckedUnlessHeld(): void
	{
		$expected = [
			self::nested('NestedReadControl.php:27', HoldingControl::class),
			self::nested('NestedReadControl.php:28', HoldingControl::class),
			self::nested('NestedReadControl.php:29', InnerControl::class),
			self::missing('NestedReadControl.php:30', HoldingControl::class),
			self::nested('NestedReadControl.php:38', HoldingControl::class),
			self::nested('NestedReadControl.php:41', HoldingControl::class, 'added'),
			self::missing('NestedReadControl.php:43', HoldingControl::class),
			"NestedReadControl.php:50 orisai.nette.component.constantExistenceCheck Component 'nope' in isset() never exists on "
				. HoldingControl::class . '. | No path holds it here, and no factory creates it.',
			self::nested('NestedReadControl.php:56', HoldingControl::class),
		];
		$notGiven = [25, 32, 74];
		foreach ([10, 11, 18, 20, 23, 25, 32, 39, 42, 50, 58, 60, 64, 67, 70, 74] as $line) {
			$at = 'NestedReader.php:' . $line;
			$expected[] = in_array($line, $notGiven, true)
				? self::missing($at, HoldingControl::class)
				: self::nested($at, HoldingControl::class);
		}

		$expected[] = self::nested('script.php:7', HoldingControl::class);
		self::assertSame($expected, $this->findings(['NestedReadControl.php', 'NestedReader.php', 'script.php']));
	}

	public function testAReadFromAComponentOfTheClassTheOverrideDeclaresIsJudgedOnThatClass(): void
	{
		self::assertSame([
			self::missing('ConditionalReadControl.php:33', HoldingControl::class),
			self::nested('ConditionalReadControl.php:34', InnerControl::class, 'nope', ConditionalReadControl::class),
			self::missing('DeclaringReadControl.php:34', HoldingControl::class),
			self::missing('DeclaringReadControl.php:36', HoldingControl::class),
			self::missing('DeclaringReadControl.php:39', HoldingControl::class),
			self::opaque(
				'DeclaringReadControl.php:40',
				'missing',
				DeclaringReadControl::class,
				DeclaringReadControl::class,
			),
		], $this->findings(['ConditionalReadControl.php', 'DeclaringReadControl.php']));
	}

	public function testAChildOfAComponentAnOverrideOfASubclassMayGiveMayExist(): void
	{
		$expected = [
			self::possible('ExtendedControl.php:18', InnerControl::class),
			self::possible('ExtendedControl.php:20', InnerControl::class),
			self::missing('ExtendedControl.php:22', InnerControl::class),
			self::missing('ExtendedControl.php:27', ExtendedControl::class),
			self::possible('ExtendedControl.php:28', HoldingControl::class),
			self::possible('ExtendedControl.php:29', InnerControl::class),
			self::possible('ExtendedControl.php:32', InnerControl::class, 'a b'),
			self::missing('ExtendedControl.php:40', ExtendedControl::class),
		];
		foreach ([12, 13, 15, 21, 23, 26, 33, 36, 43, 45, 49] as $line) {
			$at = 'ExtendedReader.php:' . $line;
			$expected[] = $line === 15
				? self::missing($at, HoldingControl::class)
				: self::possible($at, HoldingControl::class);
		}

		$expected[] = self::missing('ExtendedReader.php:55', ExtendedControl::class);
		$expected[] = self::missing('ExtendedReader.php:56', HoldingControl::class);
		foreach ([66, 67, 69, 71] as $line) {
			$expected[] = self::nested('ExtendedReader.php:' . $line, HoldingControl::class);
		}

		$expected[] = self::possible('ExtendedReader.php:73', HoldingControl::class);
		$expected[] = self::opaque(
			'ExtendedReader.php:75',
			'nope',
			NestedReadControl::class,
			NestedReadControl::class,
		);
		self::assertSame(
			$expected,
			$this->findings(['ExtendedControl.php', 'ExtendedReader.php', 'ExtendingControl.php']),
		);
	}

	private static function possible(string $at, string $owner, string $name = 'nope'): string
	{
		return sprintf(
			"%s orisai.nette.component.possiblyNoSuchComponent Component '%s' may not exist on %s. | The container may hold"
				. ' children the analysis does not name: the subclass %s overrides offsetGet(). Check isset($container[\'%s\'])'
				. ' before reading it.',
			$at,
			$name,
			$owner,
			ExtendingControl::class,
			$name,
		);
	}

	/**
	 * @param list<string> $files
	 * @return list<string>
	 */
	private function findings(array $files): array
	{
		$findings = [];
		foreach ($this->gatherAnalyserErrors(
			array_map(static fn (string $file): string => __DIR__ . '/OverriddenReads/' . $file, $files),
		) as $error) {
			$findings[] = sprintf(
				'%s:%d %s %s | %s',
				basename($error->getFile()),
				$error->getLine() ?? 0,
				$error->getIdentifier() ?? '',
				preg_replace('~(AnonymousClass)[0-9a-f]+~', '$1', $error->getMessage()),
				$error->getTip() ?? '',
			);
		}

		natsort($findings);

		return array_values($findings);
	}

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$children = self::getContainer()->getService('orisai.nette.component.children');
		assert($children instanceof ComponentChildren);
		$existence = self::getContainer()->getService('orisai.nette.component.childExistence');
		assert($existence instanceof ChildExistence);
		$overridden = self::getContainer()->getService('orisai.nette.component.overriddenReads');
		assert($overridden instanceof OverriddenReads);

		return new JudgedRule(
			new ComponentExistenceRule(
				TestGuard::of(self::getContainer()),
				$tracer,
				$children,
				self::getContainer()->getByType(ReflectionProvider::class),
				$existence,
				true,
				$overridden,
			),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/OverriddenReads/phpstan.neon'];
	}

}
