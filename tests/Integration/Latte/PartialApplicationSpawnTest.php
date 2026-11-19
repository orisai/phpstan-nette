<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;

// PHP 8.6's partial function application (php-parser 5.9 parses `f(?, 1)` with an ArgPlaceholder): a call that
// creates a closure, as a first-class callable does, and whose arguments the library never reads as Args.
final class PartialApplicationSpawnTest extends BaseTestCase
{

	public function testPartialApplicationsAreCallablesNotCalls(): void
	{
		// PHPStan 2.3.5 itself fails on a partial application (an internal error in its ArgumentsHandler).
		InstalledVersionsGuard::requirePhpstan('>=2.3.6');
		$project = ScratchProject::create('partial-application');
		try {
			$project->write('src/PfaPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class PfaPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$set = $this->getTemplate()->setFile(?);
		$set(__DIR__ . '/default.latte');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$add = $form->addText(?, 'Label');
		$add('name');
		$form->addText('real')->setRequired(?);

		return $form;
	}

}
PHP);
			$project->write('src/default.latte', "default\n");
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80600,
					'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertStringNotContainsString('Warning', $result['stderr']);
		self::assertSame([], $result['messages']);
	}

}
