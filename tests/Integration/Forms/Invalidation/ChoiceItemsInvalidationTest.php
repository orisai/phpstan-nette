<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The key type of items a method in another file returns, read by the consumer's getValue() through the stored shape.
 */
final class ChoiceItemsInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testItemsChangeTheirKeyType(): void
	{
		$this->assertScenario(
			'choice-items-key-type',
			[
				$this->itemsStep('array<string, string>', 'string|null'),
				$this->itemsStep('array<mixed>', 'int|string|null'),
				$this->itemsStep('array<int, string>', 'int|null'),
			],
		);
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [$this->valueDump('int|null')];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('Items.php', $this->itemsSource('array<int, string>'));
		$scenario->write('Consumer.php', $this->consumerSource());
	}

	/**
	 * @return array{mutate: callable(InvalidationScenario): InvalidationScenario, expect: list<string>}
	 */
	private function itemsStep(string $type, string $value): array
	{
		return [
			'mutate' => fn (InvalidationScenario $scenario) => $scenario->write('Items.php', $this->itemsSource($type)),
			'expect' => [$this->valueDump($value)],
		];
	}

	private function valueDump(string $type): string
	{
		return 'Consumer.php:17 :: phpstan.dumpType :: Dumped type: ' . $type;
	}

	private function itemsSource(string $type): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class Items
{

	/** @return $type */
	abstract public function all(): array;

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

	private Items $items;

	public function __construct(Items $items)
	{
		$this->items = $items;
	}

	public function probe(): void
	{
		\PHPStan\dumpType($this['form']['s']->getValue());
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('s', 'S', $this->items->all());

		return $form;
	}

}

PHP;
	}

}
