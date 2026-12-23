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

	public function testACheckOfAnAnonymousClassIsNotAnalysedAgainWithoutAChange(): void
	{
		$scenario = $this->newScenario('existence-check-anonymous');
		try {
			$scenario->write('Anonymous.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

$control = new class extends Control {

	protected function createComponentForm(): Form
	{
		return new Form();
	}

};
var_dump(isset($control['form']['a']));

PHP);
			$expected = $scenario->pristine()->getErrorText();
			self::assertStringContainsString('orisai.nette.component.constantExistenceCheck', $expected);
			$warm = $scenario->run();
			self::assertSame($expected, $warm->getErrorText());
			self::assertSame(0, $warm->getReanalysedFiles());
		} finally {
			$scenario->cleanup();
		}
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
