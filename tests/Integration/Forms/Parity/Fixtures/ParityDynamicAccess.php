<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Closure;
use Nette\Application\UI\Control;
use Nette\ComponentModel\Container as ComponentContainer;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Form;
use Throwable;
use function get_class;
use function gettype;
use function implode;
use function is_object;
use function restore_error_handler;
use function set_error_handler;
use function strpos;
use const E_NOTICE;
use const E_WARNING;

final class ParityDynamicAccess
{

	/**
	 * A component read by a computed name: the four access forms, on a form that another package extended with a
	 * component of a type its builder never adds.
	 *
	 * @return array<string, string>
	 */
	public static function formComponentReads(): array
	{
		$form = new Form();
		$form->addText('email');
		$form->addContainer('address');
		self::addFromAnotherPackage($form);

		return self::reads($form, ['email', 'address', 'note', 'missing']);
	}

	/**
	 * @return array<string, string>
	 */
	public static function containerComponentReads(): array
	{
		$container = new class extends Control {

		};
		$child = new class extends Control {

		};
		$container->addComponent($child, 'child');

		return self::reads($container, ['child', 'missing']);
	}

	/**
	 * A value read by a computed name from an ArrayHash, an array and a mapped object: a field, a field another package
	 * added, and a name no field has.
	 *
	 * @return array<string, string>
	 */
	public static function valueReads(): array
	{
		$form = new Form();
		$form->addText('name');
		self::addFromAnotherPackage($form);

		$hash = $form->getValues();
		$array = $form->getValues('array');
		$mapped = $form->getValues(ParityScopedDto::class);

		$out = [];
		foreach (['name', 'note', 'box', 'missing'] as $name) {
			$out[$name] = implode(', ', [
				self::attempt(static fn () => $hash->$name),
				self::attempt(static fn () => $hash[$name]),
				self::attempt(static fn () => $array[$name]),
				self::attempt(static fn () => $mapped->$name),
			]);
		}

		return $out;
	}

	private static function addFromAnotherPackage(Container $container): void
	{
		$container->addComponent(new TextArea(), 'note');
	}

	/**
	 * @param list<string> $names
	 * @return array<string, string>
	 */
	private static function reads(ComponentContainer $container, array $names): array
	{
		$out = [];
		foreach ($names as $name) {
			$out[$name] = implode(', ', [
				self::attempt(static fn () => $container[$name]),
				self::attempt(static fn () => $container->offsetGet($name)),
				self::attempt(static fn () => $container->getComponent($name)),
				self::attempt(static fn () => $container->getComponent($name, false)),
			]);
		}

		return $out;
	}

	private static function attempt(Closure $read): string
	{
		$warned = null;
		set_error_handler(static function (int $level) use (&$warned): bool {
			$warned = $level === E_WARNING ? 'warning' : ($level === E_NOTICE ? 'notice' : 'other');

			return true;
		});
		try {
			$value = $read();
		} catch (Throwable $e) {
			return get_class($e);
		} finally {
			restore_error_handler();
		}

		$described = is_object($value) ? get_class($value) : gettype($value);
		if (strpos($described, '@anonymous') !== false) {
			$described = 'anonymous control';
		}

		return $warned === null ? $described : $warned . ' ' . $described;
	}

}
