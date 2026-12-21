<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The renderer setRenderer() sets in a factory in another file, which the consumer's getRenderer() reads through
 * the stored shape.
 */
final class RendererInvalidationTest extends FormsInvalidationMatrixCase
{

	public function testFactorySetsAnotherRenderer(): void
	{
		$this->assertScenario(
			'renderer-factory',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'Factory.php',
						$this->factorySource('$form->setRenderer(new CardRenderer());'),
					),
					'expect' => [$this->rendererDump('CardRenderer')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'Factory.php',
						$this->factorySource(''),
					),
					'expect' => $this->seedErrors(),
				],
			],
		);
	}

	public function testRendererClassStopsBeingARenderer(): void
	{
		$this->assertScenario(
			'renderer-class',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'Factory.php',
						$this->factorySource('$form->setRenderer(new CardRenderer());'),
					),
					'expect' => [$this->rendererDump('CardRenderer')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'CardRenderer.php',
						$this->rendererSource(null),
					),
					'expect' => [
						$this->rendererDump('Nette\Forms\FormRenderer'),
						'Factory.php:12 :: argument.type :: Parameter #1 $renderer of method Nette\Forms\Form::setRenderer()'
							. ' expects Nette\Forms\FormRenderer|null, CardRenderer given.',
					],
				],
			],
		);
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [$this->rendererDump('Nette\Forms\Rendering\DefaultFormRenderer')];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('CardRenderer.php', $this->rendererSource());
		$scenario->write('Factory.php', $this->factorySource(''));
		$scenario->write('Consumer.php', $this->consumerSource());
	}

	private function rendererDump(string $type): string
	{
		return 'Consumer.php:17 :: phpstan.dumpType :: Dumped type: ' . $type;
	}

	private function rendererSource(?string $parent = '\Nette\Forms\Rendering\DefaultFormRenderer'): string
	{
		$extends = $parent === null ? '' : ' extends ' . $parent;

		return <<<PHP
<?php declare(strict_types = 1);

class CardRenderer$extends
{

}

PHP;
	}

	private function factorySource(string $set): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Factory
{

	public function create(): Form
	{
		\$form = new Form();
		\$form->addText('name');
		$set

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
		\PHPStan\dumpType($this['form']->getRenderer());
	}

	protected function createComponentForm(): Form
	{
		return $this->factory->create();
	}

}

PHP;
	}

}
