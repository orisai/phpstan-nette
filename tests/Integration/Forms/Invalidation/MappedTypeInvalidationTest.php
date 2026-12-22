<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The classes setMappedType() may set in a factory in another file, which the consumer's getValues() reads through the
 * stored shape.
 */
final class MappedTypeInvalidationTest extends FormsInvalidationMatrixCase
{

	private const ALWAYS = '$form->setMappedType(NameDto::class);';

	private const SOMETIMES = 'if ($flag) { $form->setMappedType(NameDto::class); }';

	private const OTHER = 'if ($flag) { $form->setMappedType(NameDto::class); } else { $form->setMappedType(OtherDto::class); }';

	public function testFactoryMapsOnSomePaths(): void
	{
		$this->assertScenario(
			'mapped-type-some-paths',
			[
				$this->factoryStep(self::ALWAYS, 'NameDto'),
				$this->factoryStep(self::SOMETIMES, 'NameDto|Nette\Utils\ArrayHash{name: string}'),
				$this->factoryStep(self::OTHER, 'NameDto|OtherDto'),
				$this->factoryStep('', 'Nette\Utils\ArrayHash{name: string}'),
			],
		);
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [$this->mappedDump('Nette\Utils\ArrayHash{name: string}')];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('NameDto.php', $this->dtoSource('NameDto'));
		$scenario->write('OtherDto.php', $this->dtoSource('OtherDto'));
		$scenario->write('Factory.php', $this->factorySource(''));
		$scenario->write('Consumer.php', $this->consumerSource());
	}

	/**
	 * @return array{mutate: callable(InvalidationScenario): InvalidationScenario, expect: list<string>}
	 */
	private function factoryStep(string $map, string $values): array
	{
		return [
			'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
				'Factory.php',
				$this->factorySource($map),
			),
			'expect' => [$this->mappedDump($values)],
		];
	}

	private function mappedDump(string $type): string
	{
		return 'Consumer.php:17 :: phpstan.dumpType :: Dumped type: ' . $type;
	}

	private function dtoSource(string $class): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $class
{

	/** @api */
	public string \$name;

}

PHP;
	}

	private function factorySource(string $map): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Factory
{

	public function create(bool \$flag): Form
	{
		\$form = new Form();
		\$form->addText('name');
		$map

		return \$form;
	}

}

PHP;
	}

	private function consumerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Consumer extends \Nette\Application\UI\Control
{

	private Factory $factory;

	public function __construct(Factory $factory)
	{
		$this->factory = $factory;
	}

	public function probe(): void
	{
		\PHPStan\dumpType($this['form']->getValues());
	}

	protected function createComponentForm(): Form
	{
		return $this->factory->create($this->getParameter('flag') !== null);
	}

}

PHP;
	}

}
