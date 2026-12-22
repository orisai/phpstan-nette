<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\InheritedReadControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\InnerControl;
use Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads\OwnReadControl;
use function array_values;
use function assert;
use function basename;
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
			self::opaque('OwnReadControl.php:41', 'Grid', $own),
			"OwnReadControl.php:46 orisai.nette.component.constantExistenceCheck Component 'nope' in isset() never exists on"
				. " $own. | No path holds it here, and no factory creates it.",
			self::opaque('OwnReadControl.php:61', 'sometimes', $own),
			self::opaque('OwnReadControl.php:68', 'nope', $own),
		], $this->findings());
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

	/**
	 * @return list<string>
	 */
	private function findings(): array
	{
		$findings = [];
		foreach ($this->gatherAnalyserErrors([
			__DIR__ . '/OverriddenReads/OwnReadControl.php',
			__DIR__ . '/OverriddenReads/InheritedReadControl.php',
			__DIR__ . '/OverriddenReads/InnerControl.php',
			__DIR__ . '/OverriddenReads/OverriddenReader.php',
		]) as $error) {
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

		return new JudgedRule(
			new ComponentExistenceRule(
				TestGuard::of(self::getContainer()),
				$tracer,
				$children,
				self::getContainer()->getByType(ReflectionProvider::class),
				$existence,
				true,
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
