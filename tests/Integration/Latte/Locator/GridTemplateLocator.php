<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Locator;

use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;

final class GridTemplateLocator implements TemplateLocator
{

	public function getCalls(): array
	{
		return ['Vendorlike\Grid\DataGrid::setTemplateFile', 'Vendorlike\Grid\DataGrid::setItemsDetail'];
	}

	public function locate(LocatorCall $call): ?LocatedTemplates
	{
		$file = $call->getStringArgument(0);
		if ($file === null) {
			return null;
		}

		if ($call->getMethod() === 'Vendorlike\Grid\DataGrid::setTemplateFile') {
			return new LocatedTemplates([$file], null, false, ['grid' => new ObjectType('Vendorlike\Grid\DataGrid')]);
		}

		return new LocatedTemplates([$file], null, false, ['item' => new MixedType()], ['setTemplateParameters' => 0]);
	}

}
