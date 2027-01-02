<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function implode;
use function preg_match;
use function preg_replace;
use function str_replace;

/**
 * Creating a closure of a call (`f(...)`, `f(1, ?)`) makes none of the effects of the call.
 */
final class CreatedCallablesSpawnTest extends BaseTestCase
{

	public function testAClosureFromACallableRegistersTheMethodItNames(): void
	{
		$code = <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class HandlerPresenter extends Presenter
{

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addInteger('b');
		$form->onSuccess[] = {second};

		return $form;
	}

	private function saved(Form $form): void
	{
		dumpType($form->getValues('array'));
	}

}
PHP;
		$named = $this->analyse(['src/HandlerPresenter.php' => str_replace('{second}', "[\$this, 'saved']", $code)]);
		$wrapped = $this->analyse([
			'src/HandlerPresenter.php' => str_replace('{second}', "Closure::fromCallable([\$this, 'saved'])", $code),
		]);

		$dumped = '~^HandlerPresenter\.php:\d+ Dumped~';

		self::assertSame(
			['HandlerPresenter.php:33 Dumped type: array{a?: string, b?: int|null}'],
			self::matching($named, $dumped),
		);
		self::assertSame(
			['HandlerPresenter.php:33 Dumped type: array{a?: string, b?: int|null, ...<string, mixed>}'],
			self::matching($wrapped, $dumped),
		);
	}

	public function testAButtonHandlerFromACallableEndsTheRequestAsTheMethodItNames(): void
	{
		$code = <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class EndingPresenter extends Presenter
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('a')->setRequired();
		$form->addSubmit('send');
		$form->addSubmit('cancel')->setValidationScope([])->onClick[] = {clicked};
		$form->onSuccess[] = function (Form $form): void {
			dumpType($form->getValues('array'));
		};

		return $form;
	}

	private function clicked(): void
	{
		$this->redirect('this');
	}

}
PHP;
		$named = $this->analyse(['src/EndingPresenter.php' => str_replace('{clicked}', "[\$this, 'clicked']", $code)]);
		$wrapped = $this->analyse([
			'src/EndingPresenter.php' => str_replace('{clicked}', "Closure::fromCallable([\$this, 'clicked'])", $code),
		]);

		self::assertSame(['EndingPresenter.php:20 Dumped type: array{a: int}'], $named);
		self::assertSame(
			['EndingPresenter.php:20 Dumped type: array{a: int, ...<string, mixed>}'],
			$wrapped,
		);
	}

	public function testAPartiallyAppliedHandlerLeavesItsFormOpen(): void
	{
		$messages = $this->analyse([
			'src/HandlerPresenter.php' => <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class HandlerPresenter extends Presenter
{

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addInteger('b');
		$form->onSuccess[] = $this->saved(?);

		return $form;
	}

	public function saved(Form $form): void
	{
		dumpType($form->getValues('array'));
	}

}
PHP,
		]);

		self::assertSame(
			['HandlerPresenter.php:32 Dumped type: array{a?: string, ...<string, mixed>}'],
			self::matching($messages, '~^HandlerPresenter\.php:\d+ Dumped~'),
		);
	}

	/**
	 * `$this->method(...)` and `[$this, 'method']` register the same handler and callback.
	 */
	public function testACreatedCallableIsJudgedAsTheArrayNamingItsMethod(): void
	{
		$code = <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Control;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

final class CallbackPresenter extends Presenter
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name')->addRule({checked}, 'wrong');
		$form->addSubmit('send')->onClick[] = {clicked};
		$form->onSuccess[] = {succeeded};
		$form->onValidate[] = {validated};
		$form->onRender[] = {rendered};

		return $form;
	}

	private function checked(Control $control): bool
	{
		return $control->getValue() !== null;
	}

	private function clicked(SubmitButton $button): void
	{
		dumpType($button->getForm());
		$this->redirect('Missing:default');
	}

	private function succeeded(Form $form): void
	{
		dumpType($form->getValues('array'));
		$form['missing'];
	}

	private function validated(Form $form): void
	{
		$form->addText('late');
	}

	private function rendered(Form $form): void
	{
		dumpType($form['name']);
	}

	public function renderDefault(): void
	{
		dumpType(array_map({converted}, [1, 2]));
		dumpType($this['form']->getValues('array'));
	}

	private function converted(int $number): string
	{
		return $this->getName() . $number;
	}

}
PHP;
		$named = $this->analyse([
			'src/CallbackPresenter.php' => preg_replace('~\{(\w+)\}~', '[$this, \'$1\']', $code) ?? '',
		]);
		$created = $this->analyse([
			'src/CallbackPresenter.php' => preg_replace('~\{(\w+)\}~', '$this->$1(...)', $code) ?? '',
		]);

		self::assertContains(
			'CallbackPresenter.php:39 Dumped type: array{name: string, late?: string}',
			$created,
			implode("\n", $created),
		);
		self::assertContains("CallbackPresenter.php:40 Form component 'missing' does not exist.", $created);
		self::assertSame($named, $created);
	}

	public function testAPartiallyAppliedButtonHandlerKeepsItsForm(): void
	{
		$messages = $this->analyse([
			'src/ButtonPresenter.php' => <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Controls\SubmitButton;
use function PHPStan\dumpType;

final class ButtonPresenter extends Presenter
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->addSubmit('send')->onClick[] = $this->clicked(?);

		return $form;
	}

	public function clicked(SubmitButton $button): void
	{
		dumpType($button->getForm());
	}

}
PHP,
		]);

		self::assertSame(
			['ButtonPresenter.php:24 Dumped type: Nette\Application\UI\Form{a: string}'],
			self::matching($messages, '~^ButtonPresenter\.php:\d+ Dumped~'),
		);
	}

	public function testACreatedRenderAndParameterWriteReachNoTemplate(): void
	{
		$messages = $this->analyse([
			'src/CreatedControl.php' => <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Control;

final class CreatedControl extends Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$write = $template->setParameters(['written' => 1], ?);
		$render = $template->render(__DIR__ . '/missing.latte', ?);
		$file = $template->setFile(sprintf(?, 'x'));
		$template->render(__DIR__ . '/created.latte');
	}

}
PHP,
			'src/created.latte' => "{\$written}\n",
		]);

		self::assertSame(
			['created.latte:1 Undefined variable: $written'],
			self::matching($messages, '~^created\.latte:|missing\.latte~'),
		);
	}

	public function testWholeParametersGivenToACreatedCallableAreReadWhereItsMethodReadsThem(): void
	{
		$messages = $this->analyse([
			'src/ParametersPresenter.php' => <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class ParametersPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$parameters = $this->getParameters();
		$read = $this->read(?, $parameters);
		$one = $this->getParameter('unread', ?);
		$this->link('default', ['unread' => 1]);
	}

	/**
	 * @param array<mixed> $parameters
	 */
	private function read(string $name, array $parameters): void
	{
		$parameters[$name];
	}

}
PHP,
		]);

		self::assertSame([], self::matching($messages, '~Internal error|must be of type~'));
	}

	/**
	 * @param array<string, string> $files
	 * @return list<string>
	 */
	private function analyse(array $files): array
	{
		$project = ScratchProject::create('created-callables');
		try {
			foreach ($files as $path => $content) {
				$project->write($path, $content);
			}

			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80_600,
					'orisai' => ['nette' => ['latte' => ['enabled' => true, 'discovery' => ['enabled' => true]]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertStringNotContainsString('Warning', $result['stderr']);

		$messages = [];
		foreach ($result['messages'] as $message) {
			$messages[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		return $messages;
	}

	/**
	 * @param list<string> $messages
	 * @return list<string>
	 */
	private static function matching(array $messages, string $pattern): array
	{
		$matching = [];
		foreach ($messages as $message) {
			if (preg_match($pattern, $message) === 1) {
				$matching[] = $message;
			}
		}

		return $matching;
	}

}
