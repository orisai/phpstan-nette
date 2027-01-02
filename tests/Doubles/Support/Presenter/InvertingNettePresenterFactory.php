<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Support\Presenter;

use LogicException;
use Nette\Application\PresenterFactory;

/**
 * Nette's factory with a mapping and an inverse of its own.
 */
final class InvertingNettePresenterFactory extends PresenterFactory
{

	private const CLASSES = ['Landing' => 'App\Pages\Start', 'Broken' => 'App\Pages\Other'];

	public function formatPresenterClass(string $presenter): string
	{
		return self::CLASSES[$presenter] ?? parent::formatPresenterClass($presenter);
	}

	public function unformatPresenterClass(string $class): ?string
	{
		if ($class === self::CLASSES['Broken']) {
			throw new LogicException('No name.');
		}

		return $class === self::CLASSES['Landing'] ? 'Landing' : null;
	}

}
