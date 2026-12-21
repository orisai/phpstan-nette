<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Locator;

use LogicException;
use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use function dirname;
use function strpos;

final class MailTemplateLocator implements TemplateLocator
{

	public function getCalls(): array
	{
		return ['Vendorlike\Mail\Postman::createMessage', 'Vendorlike\Mail\Postman::createRaw'];
	}

	public function locate(LocatorCall $call): ?LocatedTemplates
	{
		if ($call->getMethod() === 'Vendorlike\Mail\Postman::createRaw') {
			return null;
		}

		$directory = dirname($call->getCallerFile()) . '/mail';
		$name = $call->getStringArgument(0);
		if ($name === 'opaque') {
			return null;
		}

		if ($name === 'throwing') {
			throw new LogicException('The locator fails.');
		}

		if ($name === 'names') {
			// @phpstan-ignore argument.type
			return new LocatedTemplates([$directory . '/names.latte'], 1, true, ['brand']);
		}

		if ($name === null) {
			$call->dependsOnDirectoryListing($directory);

			return new LocatedTemplates([$directory . '/*.latte'], 1, true, self::addedVariables($call));
		}

		return new LocatedTemplates(
			[$directory . '/' . $name . '.latte'],
			1,
			strpos($name, 'engine-') !== 0,
			self::addedVariables($call),
		);
	}

	/**
	 * @return array<string, Type>
	 */
	private static function addedVariables(LocatorCall $call): array
	{
		$class = $call->getReflectionProvider()->getClass('Vendorlike\Mail\Postman');
		$file = $class->getFileName();
		if ($file !== null) {
			$call->dependsOnFile($file);
		}

		$names = [];
		foreach ($class->getConstant('TEMPLATE_VARIABLES')->getValueType()->getConstantArrays() as $array) {
			foreach ($array->getValueTypes() as $value) {
				foreach ($value->getConstantStrings() as $string) {
					$names[$string->getValue()] = new StringType();
				}
			}
		}

		return $names;
	}

}
