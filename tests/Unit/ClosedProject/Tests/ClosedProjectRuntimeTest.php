<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject\Tests;

use Closure;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Nette\InvalidStateException;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\BothControl;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\FakedControl;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\HelperControl;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\MockedControl;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\OverriddenControl;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\OverridingControl;
use Throwable;
use function get_class;

// What build() of each fixture control does at runtime, through the real object and through each kind of test double:
// the runtime side of docs/internals/closed-project-combinations.md. The analysis reads build() of each class as
// written; a test double runs another prepare(), or no build() at all.
final class ClosedProjectRuntimeTest extends BaseTestCase
{

	public function testTheRealObjectsThrowWhereNoOverrideAttaches(): void
	{
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => (new HelperControl())->build()));
		self::assertSame(
			InvalidStateException::class,
			self::thrownBy(static fn () => (new OverriddenControl())->build()),
		);
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => (new MockedControl())->build()));
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => (new FakedControl())->build()));
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => (new BothControl())->build()));
	}

	public function testAProductionSubclassAttaches(): void
	{
		self::assertNull(self::thrownBy(static fn () => (new OverridingControl())->build()));
	}

	public function testAHandWrittenDoubleAttaches(): void
	{
		self::assertNull(self::thrownBy(static fn () => (new FakeFakedControl())->build()));
		self::assertNull(self::thrownBy(static fn () => (new FakeBothControl())->build()));
	}

	public function testAPartialMockReplacingTheHelperRunsTheAnalysedBodyWithAnotherHelper(): void
	{
		$silent = $this->createPartialMock(MockedControl::class, ['prepare']);
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => $silent->build()));

		$attaching = $this->createPartialMock(MockedControl::class, ['prepare']);
		$attaching->method('prepare')->willReturnCallback(static function (Form $form, TextInput $input): void {
			$form->addComponent($input, 'input');
		});
		self::assertNull(self::thrownBy(static fn () => $attaching->build()));

		$both = $this->createPartialMock(BothControl::class, ['prepare']);
		$both->method('prepare')->willReturnCallback(static function (Form $form, TextInput $input): void {
			$form->addComponent($input, 'input');
		});
		self::assertNull(self::thrownBy(static fn () => $both->build()));
	}

	public function testAFullMockRunsNoneOfTheAnalysedBody(): void
	{
		$mock = $this->createMock(MockedControl::class);
		self::assertNull(self::thrownBy(static fn () => $mock->build()));
	}

	public function testAMockBuiltWithoutTheConstructorSkipsIt(): void
	{
		$mock = $this->getMockBuilder(MockedControl::class)
			->disableOriginalConstructor()
			->onlyMethods(['prepare'])
			->getMock();
		self::assertSame(InvalidStateException::class, self::thrownBy(static fn () => $mock->build()));
	}

	/**
	 * @param Closure(): void $call
	 */
	private static function thrownBy(Closure $call): ?string
	{
		try {
			$call();
		} catch (Throwable $e) {
			return get_class($e);
		}

		return null;
	}

}
