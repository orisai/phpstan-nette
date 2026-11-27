<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Tracing;

use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Utils\ArrayHash;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function iterator_to_array;

/**
 * The model FormsTraceHooks keeps of SmartObject's `$values` on a form or a container, against the installed
 * nette/forms: Container declares no such property, `@property` names it, reading it is getValues() and writing it
 * setValues(), and neither adds nor removes a component.
 */
final class ValuesPropertyModelTest extends BaseTestCase
{

	public function testTheValuesPropertyIsGetValuesAndSetValues(): void
	{
		$reflection = new ReflectionClass(Container::class);
		self::assertFalse($reflection->hasProperty('values'));
		self::assertMatchesRegularExpression(
			'~@property\s+ArrayHash(<mixed>)?\s+\$values~',
			(string) $reflection->getDocComment(),
		);

		$form = new Form();
		$name = $form->addText('name');
		$box = $form->addContainer('box');
		$city = $box->addText('city');
		$names = self::names($form);

		$form->values = ArrayHash::from(['name' => 'a', 'box' => ['city' => 'b']]);
		self::assertSame('a', $name->getValue());
		self::assertSame('b', $city->getValue());
		self::assertEquals($form->getValues(), $form->values);
		self::assertEquals($box->getValues(), $box->values);
		self::assertSame($names, self::names($form));
	}

	/**
	 * @return list<string>
	 */
	private static function names(Container $container, string $prefix = ''): array
	{
		$names = [];
		foreach (iterator_to_array($container->getComponents()) as $name => $component) {
			$names[] = $prefix . $name;
			if ($component instanceof Container) {
				$names = [...$names, ...self::names($component, $prefix . $name . '-')];
			}
		}

		return $names;
	}

}
