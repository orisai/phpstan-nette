<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;

final class ComponentTreeStateTest extends TestCase
{

	use VersionGroupGate;

	public function testAChildPresentOnOnePathIsMaybeAndHoldsWhatEitherHolds(): void
	{
		$base = ComponentTreeState::empty()->withParent('p');
		$left = $base->withPresent('p', 'a', ['x' => true])->withPresent('p', 'b', ['y' => true]);
		$right = $base->withPresent('p', 'a', ['z' => true]);
		$joined = $left->joinedWith($right, '');
		assert($joined instanceof ComponentTreeState);

		self::assertSame(Certainty::HAPPENS, $joined->presence('p', 'a'));
		self::assertSame(['x' => true, 'z' => true], $joined->held('p', 'a'));
		self::assertSame(Certainty::MAYBE, $joined->presence('p', 'b'));
		self::assertSame(Certainty::NEVER, $joined->presence('p', 'c'));
	}

	public function testOpenReasonsJoinAndAnOpenContainerMayHoldAnyChildOneRemovedIncluded(): void
	{
		$base = ComponentTreeState::empty()->withParent('p')->withPresent('p', 'a', [])->withAbsent('p', 'a');
		$open = $base->withOpened('p', ComponentTreeState::ESCAPED);
		$joined = $base->joinedWith($open, '');
		assert($joined instanceof ComponentTreeState);

		self::assertSame(Certainty::NEVER, $base->presence('p', 'a'));
		self::assertSame(Certainty::MAYBE, $open->presence('p', 'a'));
		self::assertSame(Certainty::MAYBE, $joined->presence('p', 'a'));
		self::assertSame([ComponentTreeState::ESCAPED], $joined->openReasons('p'));
	}

	public function testAContainerOnlyOnePathFollowsKeepsWhatThatPathKnows(): void
	{
		$left = ComponentTreeState::empty()->withParent('p')->withPresent('p', 'a', []);
		$joined = $left->joinedWith(ComponentTreeState::empty()->withParent('q'), '');
		assert($joined instanceof ComponentTreeState);

		self::assertSame(Certainty::HAPPENS, $joined->presence('p', 'a'));
		self::assertSame(Certainty::UNKNOWN, $joined->presence('r', 'a'));
	}

	public function testAChildIsNamedByItsParentAndNameUpToTheDepthCap(): void
	{
		self::assertSame('cmp:@this/a', ComponentTree::childId('@this', 'a'));
		self::assertSame('cmp:@this/*', ComponentTree::childId('@this', null));
		foreach (['@this', '@new:Form@/a/b/c/d/e/f/g/h/i/j.php:1'] as $id) {
			for ($depth = 0; $depth < ComponentTree::MAX_DEPTH; $depth++) {
				$id = ComponentTree::childId($id, 'a');
				self::assertNotNull($id);
			}

			self::assertNull(ComponentTree::childId($id, 'a'));
		}
	}

}
