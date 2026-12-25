<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Nette\Application\UI\Control;
use Nette\Application\UI\Multiplier;
use Nette\ComponentModel\IComponent;
use Tests\OriPhpstan\Nette\Doubles\Component\Multiplier\MultiplierRow;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/**
 * What the multiplier model claims of the installed nette/application: a child it lacks is what its factory gives for the
 * name and the multiplier, attached under that name.
 */
final class NetteApplicationBodyModelTest extends BaseTestCase
{

	public function testTheChildIsWhatTheFactoryGives(): void
	{
		$handed = [];
		$row = new MultiplierRow();
		$rows = new Multiplier(static function (string $name, Multiplier $multiplier) use (&$handed, $row): Control {
			$handed[] = [$name, $multiplier];

			return $row;
		});
		self::assertSame($row, $rows['5']);
		self::assertSame($row, $rows->getComponent('5'));
		self::assertSame([['5', $rows]], $handed);
		self::assertSame($rows, $row->getParent());
		self::assertSame('5', $row->getName());
	}

	public function testTheFactoryIsAnyCallable(): void
	{
		$rows = new Multiplier([$this, 'create']);
		self::assertInstanceOf(MultiplierRow::class, $rows['5']);
	}

	public function create(): IComponent
	{
		return new MultiplierRow();
	}

}
