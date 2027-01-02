<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\EditorMode;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;

/**
 * A project analysed by paths of the command line has the findings of the same paths in the configuration, in the
 * editor mode too.
 */
final class CommandLinePathsTest extends LatteInvalidationMatrixCase
{

	private const EditedControl = 'CalledControl.php';

	public function testTheFindingsAreTheSameWhicheverWayThePathsAreGiven(): void
	{
		$this->setParameter('projectType', 'closed');
		$scenario = $this->newScenario('command-line-paths');
		try {
			$this->seedProject($scenario);
			$edited = str_replace("'title'", '1', self::calledControl());
			$copy = 'editor/' . self::EditedControl;

			$configured = $scenario->settle()->getErrorText();
			$configuredEdit = $scenario->edited(self::EditedControl, $edited, $copy)->getErrorText();

			$scenario->configurePaths(false);
			$given = $scenario->pristine();
			self::assertSame($configured, $given->getErrorText());
			self::assertSame($configured, $scenario->run()->getErrorText(), 'a warm run');
			self::assertSame(
				$configuredEdit,
				$scenario->edited(self::EditedControl, $edited, $copy)->getErrorText(),
				'the editor mode',
			);

			self::assertStringContainsString('orphan.latte:1 :: orisai.nette.latte.orphanTemplate', $configured);
			self::assertStringContainsString('uncalled.latte:1 :: orisai.nette.latte.orphanTemplate', $configured);
			self::assertStringNotContainsString('called.latte:1 :: orisai.nette.latte.orphanTemplate', str_replace(
				'uncalled.latte',
				'',
				$configured,
			));
			self::assertStringContainsString(
				'FinalControl.php:14 :: orisai.nette.component.unattachedParentAccess',
				$configured,
				'certain, as no class extends the control',
			);
			self::assertNotSame($configured, $configuredEdit);
		} finally {
			$scenario->cleanup();
		}
	}

	private function seedProject(InvalidationScenario $scenario): void
	{
		$this->seed($scenario);
		$scenario->write(self::EditedControl, self::calledControl());
		$scenario->write('called.latte', "{\$title|upper}\n");
		$scenario->write('orphan.latte', "{\$title}\n");
		$scenario->write('uncalled.latte', "{\$title}\n");
		$scenario->write('scratch-caller.php', <<<'PHP'
<?php declare(strict_types = 1);

function scratchCall(CalledControl $control): void
{
	$control->show();
}

PHP);
		$scenario->write('FinalControl.php', <<<'PHP'
<?php declare(strict_types = 1);

class FinalControl extends \Nette\Application\UI\Control
{

	public function build(): void
	{
		$form = new \Nette\Forms\Form();
		$input = new \Nette\Forms\Controls\TextInput();
		$this->prepare($form, $input);
		$input->setRequired();
		$form->addText('x');

		$input->getForm();
	}

	protected function prepare(\Nette\Forms\Form $form, \Nette\Forms\Controls\TextInput $input): void
	{
		$input->setOption('x', 1);
	}

}

PHP);
	}

	private static function calledControl(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class CalledControl extends \Nette\Application\UI\Control
{

	public function show(): void
	{
		$this->template->title = 'title';
		$this->template->setFile(__DIR__ . '/called.latte');
		$this->template->render();
	}

	public function neverCalled(): void
	{
		$this->template->title = 'title';
		$this->template->setFile(__DIR__ . '/uncalled.latte');
		$this->template->render();
	}

}

PHP;
	}

}
