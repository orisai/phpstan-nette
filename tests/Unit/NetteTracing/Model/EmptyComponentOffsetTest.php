<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\UnderPresenter;

/**
 * empty() of a child runs offsetExists() (which runs the factory), then offsetGet() where the child exists: false for
 * a child held or created, true for a missing one, which does not throw.
 */
final class EmptyComponentOffsetTest extends BaseTestCase
{

	public function testAChildOfAForm(): void
	{
		$form = new Form();
		$form->addText('a');
		self::assertSame([false, true], self::emptiness($form, 'a', 'nope'));
	}

	public function testAChildAFactoryCreates(): void
	{
		$control = new class extends Control {

			protected function createComponentGrid(): IComponent
			{
				return new class extends Control {

				};
			}

		};
		self::assertSame([false, true], self::emptiness(UnderPresenter::attach($control), 'grid', 'nope'));
	}

	/**
	 * @param Form|Control $container
	 * @return array{bool, bool}
	 */
	private static function emptiness($container, string $held, string $missing): array
	{
		// @phpstan-ignore empty.notAllowed, empty.notAllowed
		return [empty($container[$held]), empty($container[$missing])];
	}

}
