<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * The factory a check of `$this['form']['a']` runs, declared by a grandparent in another file.
 */
final class ExistenceCheckInvalidationTest extends FormsInvalidationMatrixCase
{

	private const ALWAYS = "Consumer.php:8 :: orisai.nette.component.constantExistenceCheck :: Form component 'a' on left side of ?? always exists.";

	public function testAGrandparentLosesAndRegainsTheFactory(): void
	{
		$this->assertScenario(
			'existence-check-grandparent',
			[
				['mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'Top.php',
					$this->topSource(''),
				), 'expect' => []],
				['mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
					'Top.php',
					$this->topSource($this->factorySource()),
				), 'expect' => [self::ALWAYS]],
			],
		);
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [self::ALWAYS];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('Top.php', $this->topSource($this->factorySource()));
		$scenario->write(
			'Middle.php',
			"<?php declare(strict_types = 1);\n\nabstract class Middle extends Top\n{\n\n}\n",
		);
		$scenario->write('Consumer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Consumer extends Middle
{

	public function probe(): void
	{
		var_dump($this['form']['a'] ?? null);
	}

}

PHP);
	}

	private function topSource(string $factory): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

abstract class Top extends \Nette\Application\UI\Control
{

$factory
}

PHP;
	}

	private function factorySource(): string
	{
		return <<<'PHP'
	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('a');

		return $form;
	}

PHP;
	}

}
