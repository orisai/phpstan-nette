<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\Application\UI\Control;
use Nette\DI\Container;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;
use function is_string;

final class TypedAddsHandler
{

	private VendorSheet $sheet;

	private Container $container;

	public function __construct(VendorSheet $sheet, Container $container)
	{
		$this->sheet = $sheet;
		$this->container = $container;
	}

	/**
	 * @param mixed $value
	 */
	public function narrowed($value): void
	{
		if (is_string($value)) {
			$this->sheet->setValue($value);
		}
	}

	/**
	 * @param mixed $value
	 */
	public function wide($value): void
	{
		$this->sheet->setValue($value);
	}

	public function serviceChain(TypedAddsPresenter $presenter, string $label): void
	{
		$this->container->getByType(VendorSheet::class)->setValue($presenter);
		$this->container->getByType(VendorSheet::class)->setValue($label);
	}

	/**
	 * @param mixed $target
	 */
	public function documented($target): void
	{
		/** @var VendorSheet $target */
		$target['outside'] = new Control();
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function extracted(array $data): void
	{
		$value = 'text';
		extract($data);
		$this->sheet->setValue($value);
	}

}
