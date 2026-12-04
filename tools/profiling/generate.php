<?php declare(strict_types = 1);

// Generates a Nette application shaped like the reference consumer (proportions, not code).
// usage: php generate.php <out dir> <lib dir> [presenters=200] [formControls=300] [grids=100] [scripts=200] [models=2000]

[$_, $out, $lib] = $argv;
$P = (int) ($argv[3] ?? 200);
$F = (int) ($argv[4] ?? 300);
$G = (int) ($argv[5] ?? 100);
$L = (int) ($argv[6] ?? 200);
$M = (int) ($argv[7] ?? 2000);
$H = 20; // form helpers
$B = 5; // base builders
mt_srand(42);

function w(string $path, string $code): void
{
	@mkdir(dirname($path), 0777, true);
	file_put_contents($path, $code);
}

function pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }

@mkdir($out, 0777, true);
@symlink($lib . '/vendor', $out . '/vendor');
w("$out/composer.json", json_encode(['name' => 'gen/app', 'type' => 'project', 'autoload' => ['psr-4' => ['Gen\\' => 'app/']]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$a = "$out/app";

// ---------------------------------------------------------------- forms infrastructure
w("$a/Forms/SharedMethods.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Forms;

use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

trait SharedMethods
{

	/**
	 * @param string|int $name
	 */
	public function addContainer($name): AppContainer
	{
		$control = new AppContainer();
		$control->currentGroup = $this->currentGroup;
		if ($this->currentGroup !== null) {
			$this->currentGroup->add($control);
		}

		return $this[$name] = $control;
	}

	/**
	 * @param string|\Stringable|null $label
	 */
	public function addEmail(string $name, $label = null, int $maxLength = 255): TextInput
	{
		$control = $this->addText($name, $label, null, $maxLength);
		$control->setHtmlType('email');
		$control->addCondition(Form::Filled)
			->addRule(Form::Email, 'Enter a valid e-mail address.');

		return $control;
	}

	/**
	 * @param callable(AppContainer): void $factory
	 * @param int<0, max> $createDefault
	 *
	 * @form-adds $name Gen\Forms\AppReplicator
	 */
	public function addDynamic(string $name, callable $factory, int $createDefault = 0, bool $forceDefault = false): AppReplicator
	{
		$control = new AppReplicator($factory, $createDefault, $forceDefault);
		$control->containerClass = AppContainer::class;
		$control->currentGroup = $this->currentGroup;

		return $this[$name] = $control;
	}

	/**
	 * @param string|\Stringable|null $caption
	 *
	 * @form-adds $name
	 */
	public function addSubmit(string $name, $caption = null, ?\Closure $onSubmit = null): AppSubmitButton
	{
		$control = $this[$name] = new AppSubmitButton($caption);
		if ($onSubmit !== null) {
			$control->onClick[] = $onSubmit;
		}

		return $control;
	}

	/**
	 * @form-disabler
	 */
	public function setDisabled(): void
	{
		foreach ($this->getComponents(true, BaseControl::class) as $control) {
			$control->setDisabled();
		}
	}

}
PHP);
w("$a/Forms/AppForm.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Forms;\n\nclass AppForm extends \\Nette\\Application\\UI\\Form\n{\n\n\tuse SharedMethods;\n\n}\n");
w("$a/Forms/AppContainer.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Forms;\n\nfinal class AppContainer extends \\Nette\\Forms\\Container\n{\n\n\tuse SharedMethods;\n\n}\n");
w("$a/Forms/AppReplicator.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Forms;\n\nfinal class AppReplicator extends \\Kdyby\\Replicator\\Container\n{\n\n\tuse SharedMethods;\n\n}\n");
w("$a/Forms/AppSubmitButton.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Forms;

use Kdyby\Replicator\Container as ReplicatorContainer;
use Nette\Forms\Controls\SubmitButton;

final class AppSubmitButton extends SubmitButton
{

	public function addRemoveOnClick(?callable $callback = null): self
	{
		$this->setValidationScope([]);
		$this->onClick[] = function (SubmitButton $button) use ($callback): void {
			/** @var ReplicatorContainer $replicator */
			$replicator = $button->lookup(ReplicatorContainer::class);
			if ($callback !== null) {
				$callback($replicator, $button->getParent());
			}

			$replicator->remove($button->getParent());
		};

		return $this;
	}

	public function addCreateOnClick(bool $allowEmpty = false): self
	{
		$this->onClick[] = function (SubmitButton $button) use ($allowEmpty): void {
			/** @var ReplicatorContainer $replicator */
			$replicator = $button->lookup(ReplicatorContainer::class);
			if ($allowEmpty || $replicator->isAllFilled()) {
				$replicator->createOne();
			}
		};

		return $this;
	}

}
PHP);
w("$a/Forms/FormFactory.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Forms;

use Nette\Localization\Translator;

final class FormFactory
{

	private ?Translator $translator;

	public function __construct(?Translator $translator = null)
	{
		$this->translator = $translator;
	}

	public function create(): AppForm
	{
		$form = new AppForm();
		$form->setTranslator($this->translator);
		$form->addProtection('Expired, send again.');

		return $form;
	}

	public function createPlain(): AppForm
	{
		$form = new AppForm();
		$form->setTranslator($this->translator);

		return $form;
	}

}
PHP);

// ---------------------------------------------------------------- 20 helpers
$fieldKinds = [
	fn (string $n) => "\$c->addText('$n', '" . ucfirst($n) . "')->setRequired('Fill $n.')->addRule(\\Nette\\Forms\\Form::MaxLength, null, 120);",
	fn (string $n) => "\$c->addEmail('$n', 'E-mail');",
	fn (string $n) => "\$c->addSelect('$n', 'Pick', ['a' => 'A', 'b' => 'B', 'c' => 'C'])->setPrompt('-');",
	fn (string $n) => "\$c->addCheckbox('$n', 'Flag');",
	fn (string $n) => "\$c->addInteger('$n', 'Number')->addRule(\\Nette\\Forms\\Form::Range, null, [0, 100]);",
	fn (string $n) => "\$c->addTextArea('$n', 'Text', 40, 4)->setNullable();",
	fn (string $n) => "\$c->addHidden('$n');",
	fn (string $n) => "\$c->addRadioList('$n', 'Choice', [1 => 'One', 2 => 'Two']);",
	fn (string $n) => "\$c->addText('{$n}', 'Code')->addCondition(\\Nette\\Forms\\Form::Filled)->addRule(\\Nette\\Forms\\Form::Pattern, 'Bad', '[A-Z]+');",
];
$helpersStatic = [];
for ($h = 0; $h < $H; $h++) {
	$static = $h % 2 === 0;
	$lines = [];
	$n = 4 + ($h % 5);
	for ($i = 0; $i < $n; $i++) {
		$lines[] = "\t\t" . $fieldKinds[($h + $i) % count($fieldKinds)]("h{$h}f{$i}");
	}

	$kind = $h % 4;
	if ($kind === 1) {
		// a container helper
		$body = "\t\t\$c = \$parent->addContainer(\$name);\n" . implode("\n", $lines) . "\n\t\tif (\$withNote) {\n\t\t\t\$c->addTextArea('note');\n\t\t}\n\n\t\treturn \$c;";
		$sig = "\\Nette\\Forms\\Container \$parent, string \$name, bool \$withNote = false): \\Nette\\Forms\\Container";
	} elseif ($kind === 2) {
		// a replicator helper
		$body = "\t\t\$rows = \$parent->addDynamic(\$name, function (AppContainer \$c): void {\n" . implode("\n", array_map(fn ($l) => "\t" . $l, $lines)) . "\n\t\t\t\$c->addSubmit('remove', 'Remove')->addRemoveOnClick();\n\t\t}, 1);\n\t\t\$rows->addSubmit('add', 'Add')->setValidationScope([])->addCreateOnClick();\n\n\t\treturn \$rows;";
		$sig = "AppForm \$parent, string \$name, bool \$withNote = false): AppReplicator";
	} else {
		$body = "\t\t\$c = \$parent;\n" . implode("\n", $lines) . "\n\t\tif (\$withNote) {\n\t\t\t\$c->addText('h{$h}extra');\n\t\t}\n\n\t\treturn \$c;";
		$sig = "\\Nette\\Forms\\Container \$parent, string \$name = '', bool \$withNote = false): \\Nette\\Forms\\Container";
	}

	$mods = $static ? 'public static function' : 'public function';
	$helpersStatic[$h] = $static;
	w("$a/Forms/Helpers/Helper{$h}.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Forms\\Helpers;\n\nuse Gen\\Forms\\AppContainer;\nuse Gen\\Forms\\AppForm;\nuse Gen\\Forms\\AppReplicator;\n\nfinal class Helper{$h}\n{\n\n\t$mods add(" . $sig . "\n\t{\n$body\n\t}\n\n\tpublic " . ($static ? 'static ' : '') . "function describe(): string\n\t{\n\t\treturn 'helper $h';\n\t}\n\n}\n");
}

function helperCall(int $h, string $target, array $helpersStatic, string $name, string $self = '$this'): string
{
	$withNote = $h % 3 === 0 ? 'true' : 'false';
	$recv = $helpersStatic[$h] ? "\\Gen\\Forms\\Helpers\\Helper{$h}::" : "(new \\Gen\\Forms\\Helpers\\Helper{$h}())->";
	if ($h % 4 === 2 && $target !== '$form') {
		$target = '$form';
	}

	return "{$recv}add($target, '$name', $withNote);";
}

// ---------------------------------------------------------------- base control + 5 base builders
w("$a/Control/BaseControl.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Control;

use Nette\Application\UI\Control;

/**
 * @property-read \Nette\Bridges\ApplicationLatte\Template $template
 */
abstract class BaseControl extends Control
{

	public function render(): void
	{
		$this->template->setFile($this->getTemplateFilePath());
		$this->template->render();
	}

	protected function getTemplateFilePath(): string
	{
		$reflection = new \ReflectionClass($this);

		return dirname((string) $reflection->getFileName()) . '/templates/' . lcfirst($reflection->getShortName()) . '.latte';
	}

}
PHP);

$baseBodies = [
	// 0: template method with an abstract hook and a stored method handler
	<<<'PHP'
	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->create();
		$this->configure($form);
		$form->addSubmit('save', 'Save');
		$form->onSuccess[] = [$this, 'formSucceeded'];

		return $form;
	}

	abstract protected function configure(AppForm $form): void;

	/**
	 * @param array<string, mixed> $values
	 */
	abstract public function formSucceeded(AppForm $form, array $values): void;
PHP,
	// 1: two hooks, a group and a closure handler
	<<<'PHP'
	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->create();
		$form->addGroup('Main');
		$this->buildMain($form);
		$form->addGroup('Details');
		$this->buildDetails($form);
		$form->addSubmit('save', 'Save');
		$form->addSubmit('cancel', 'Cancel')->setValidationScope([]);
		$form->onSuccess[] = function (AppForm $form, array $values): void {
			$this->saved($values);
		};

		return $form;
	}

	abstract protected function buildMain(AppForm $form): void;

	protected function buildDetails(AppForm $form): void
	{
		$form->addTextArea('remark', 'Remark');
	}

	/**
	 * @param array<string, mixed> $values
	 */
	abstract protected function saved(array $values): void;
PHP,
	// 2: a container per section, filled by a hook given the container
	<<<'PHP'
	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->create();
		$form->addHidden('id');
		$section = $form->addContainer('section');
		$this->section($section);
		$form->addSubmit('save', 'Save');
		$form->onValidate[] = [$this, 'validateForm'];
		$form->onSuccess[] = [$this, 'formSucceeded'];

		return $form;
	}

	abstract protected function section(\Nette\Forms\Container $section): void;

	public function validateForm(AppForm $form): void
	{
		if ($form['id']->getValue() === '') {
			$form->addError('Missing id');
		}
	}

	/**
	 * @param array<string, mixed> $values
	 */
	abstract public function formSucceeded(AppForm $form, array $values): void;
PHP,
	// 3: plain form without protection and with defaults read from a model
	<<<'PHP'
	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->createPlain();
		$this->fields($form);
		$form->addSubmit('send', 'Send');
		$form->setDefaults($this->defaults());
		$form->onSuccess[] = [$this, 'formSucceeded'];
		$form->onError[] = function (AppForm $form): void {
			$this->flashMessage('Errors', 'danger');
		};

		return $form;
	}

	abstract protected function fields(AppForm $form): void;

	/**
	 * @return array<string, mixed>
	 */
	protected function defaults(): array
	{
		return [];
	}

	/**
	 * @param array<string, mixed> $values
	 */
	abstract public function formSucceeded(AppForm $form, array $values): void;
PHP,
	// 4: header fields and replicated rows built by hooks
	<<<'PHP'
	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->create();
		$this->header($form);
		$rows = $form->addDynamic('rows', function (AppContainer $row): void {
			$this->row($row);
			$row->addSubmit('remove', 'Remove')->addRemoveOnClick();
		}, 1);
		$rows->addSubmit('add', 'Add row')->setValidationScope([])->addCreateOnClick();
		$form->addSubmit('save', 'Save')->onClick[] = [$this, 'saveClicked'];

		return $form;
	}

	abstract protected function header(AppForm $form): void;

	abstract protected function row(AppContainer $row): void;

	abstract public function saveClicked(\Nette\Forms\Controls\SubmitButton $button): void;
PHP,
];
for ($b = 0; $b < $B; $b++) {
	w("$a/Control/Forms/BaseForm{$b}Control.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Forms;\n\nuse Gen\\Control\\BaseControl;\nuse Gen\\Forms\\AppContainer;\nuse Gen\\Forms\\AppForm;\nuse Gen\\Forms\\FormFactory;\n\nabstract class BaseForm{$b}Control extends BaseControl\n{\n\n\tprotected FormFactory \$formFactory;\n\n\tpublic function __construct(FormFactory \$formFactory)\n\t{\n\t\t\$this->formFactory = \$formFactory;\n\t}\n\n" . $baseBodies[$b] . "\n\n}\n");
}

// ---------------------------------------------------------------- form controls
$formFieldsOf = [];
for ($i = 0; $i < $F; $i++) {
	$b = $i % $B;
	$h1 = ($i * 7) % $H;
	$h2 = ($i * 11 + 3) % $H;
	$own = [];
	$nOwn = 3 + ($i % 6);
	for ($k = 0; $k < $nOwn; $k++) {
		$own[] = "\t\t" . $fieldKinds[($i + $k) % count($fieldKinds)]("f{$i}x{$k}");
	}

	$ownCode = str_replace('$c->', '$form->', implode("\n", $own));
	$cond = "\t\tif (\$this->extended) {\n\t\t\t\$form->addText('f{$i}ext', 'Extended');\n\t\t}";
	$names = array_map(fn ($k) => "f{$i}x{$k}", range(0, $nOwn - 1));
	$handler = "\t\t\$name = \$values['f{$i}x0'] ?? null;\n\t\tif (\$form['f{$i}x0']->getValue() !== null && \$name !== null) {\n\t\t\t\$this->repository->save((string) \$name);\n\t\t}\n\n\t\t\$this->flashMessage('Saved');\n\t\t\$this->redirect('this');";
	$uses = "use Gen\\Forms\\AppContainer;\nuse Gen\\Forms\\AppForm;\n";
	$repo = $i % max(1, $M);
	switch ($b) {
		case 0:
			$methods = "\tprotected function configure(AppForm \$form): void\n\t{\n$ownCode\n\t\t" . helperCall($h1, '$form', $helpersStatic, "g{$i}a") . "\n\t\t" . helperCall($h2, '$form', $helpersStatic, "g{$i}b") . "\n$cond\n\t}\n\n\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tpublic function formSucceeded(AppForm \$form, array \$values): void\n\t{\n$handler\n\t}";
			break;
		case 1:
			$methods = "\tprotected function buildMain(AppForm \$form): void\n\t{\n$ownCode\n\t\t" . helperCall($h1, '$form', $helpersStatic, "g{$i}a") . "\n$cond\n\t}\n\n\tprotected function buildDetails(AppForm \$form): void\n\t{\n\t\tparent::buildDetails(\$form);\n\t\t" . helperCall($h2, '$form', $helpersStatic, "g{$i}b") . "\n\t}\n\n\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tprotected function saved(array \$values): void\n\t{\n\t\t\$this->repository->save((string) (\$values['f{$i}x0'] ?? ''));\n\t\t\$this->redirect('this');\n\t}";
			break;
		case 2:
			$methods = "\tprotected function section(\\Nette\\Forms\\Container \$form): void\n\t{\n$ownCode\n\t\t" . helperCall($h1 % 4 === 2 ? ($h1 + 1) % $H : $h1, '$form', $helpersStatic, "g{$i}a") . "\n$cond\n\t}\n\n\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tpublic function formSucceeded(AppForm \$form, array \$values): void\n\t{\n\t\t\$section = \$values['section'] ?? [];\n\t\t\$this->repository->save((string) json_encode(\$section));\n\t\t\$this->redirect('this');\n\t}";
			break;
		case 3:
			$methods = "\tprotected function fields(AppForm \$form): void\n\t{\n$ownCode\n\t\t" . helperCall($h1, '$form', $helpersStatic, "g{$i}a") . "\n\t\t" . helperCall($h2, '$form', $helpersStatic, "g{$i}b") . "\n$cond\n\t}\n\n\tprotected function defaults(): array\n\t{\n\t\treturn ['f{$i}x0' => \$this->repository->defaultName()];\n\t}\n\n\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tpublic function formSucceeded(AppForm \$form, array \$values): void\n\t{\n$handler\n\t}";
			break;
		default:
			$rowFields = str_replace('$form->', '$row->', $ownCode);
			$methods = "\tprotected function header(AppForm \$form): void\n\t{\n\t\t\$form->addText('title{$i}', 'Title')->setRequired();\n\t\t" . helperCall($h1 % 4 === 2 ? ($h1 + 1) % $H : $h1, '$form', $helpersStatic, "g{$i}a") . "\n\t}\n\n\tprotected function row(AppContainer \$row): void\n\t{\n$rowFields\n\t}\n\n\tpublic function saveClicked(\\Nette\\Forms\\Controls\\SubmitButton \$button): void\n\t{\n\t\t\$form = \$button->getForm();\n\t\t\$values = \$form->getValues('array');\n\t\t\$this->repository->save((string) (\$values['title{$i}'] ?? ''));\n\t}";
	}

	$repoClass = 'Repo' . ($repo % max(1, intdiv($M, 2)));
	$code = "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Forms;\n\n$uses use Gen\\Forms\\FormFactory;\nuse Gen\\Model\\$repoClass;\n\nfinal class Form{$i}Control extends BaseForm{$b}Control\n{\n\n\tpublic bool \$extended = false;\n\n\tprivate $repoClass \$repository;\n\n\tpublic function __construct(FormFactory \$formFactory, $repoClass \$repository)\n\t{\n\t\tparent::__construct(\$formFactory);\n\t\t\$this->repository = \$repository;\n\t}\n\n$methods\n\n}\n";
	w("$a/Control/Forms/Form{$i}Control.php", $code);
	w("$a/Control/Forms/Form{$i}ControlFactory.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Forms;\n\ninterface Form{$i}ControlFactory\n{\n\n\tpublic function create(): Form{$i}Control;\n\n}\n");
	$inputs = $b === 4 ? '' : implode("\n\t", array_map(fn ($n) => "<div>{label $n /}{input $n}</div>", $names));
	$tpl = $b === 2
		? "{form form}\n\t{input id}\n\t{formContainer section}\n\t\t" . str_replace(["{label ", "{input "], ["{label ", "{input "], $inputs) . "\n\t{/formContainer}\n\t{input save}\n{/form}\n"
		: "{form form, class: 'ajax'}\n\t<ul n:if=\"\$form->hasErrors()\"><li n:foreach=\"\$form->errors as \$error\">{\$error}</li></ul>\n\t$inputs\n\t" . ($b === 4 ? "{input title$i}\n\t{foreach \$form['rows']->getContainers() as \$id => \$row}{formContainer rows-\$id}{input remove}{/formContainer}{/foreach}\n\t{input rows-add}\n\t" : '') . "{input " . ($b === 3 ? 'send' : 'save') . "}\n{/form}\n";
	w("$a/Control/Forms/templates/form{$i}Control.latte", $tpl);
	$formFieldsOf[$i] = $names;
}

// ---------------------------------------------------------------- cooperation controls: the form of a factory service a
// private property of an abstract base holds, built in the base with containers and an abstract hook, rendered by each
// final subclass's template (added 2026-11-27; the apps generated before have none)
$C = max(2, intdiv($F, 10));
w("$a/Control/Forms/BaseCooperationControl.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Control\Forms;

use Gen\Control\BaseControl;
use Gen\Forms\AppForm;
use Gen\Forms\FormFactory;

abstract class BaseCooperationControl extends BaseControl
{

	public bool $sk = false;

	public bool $readOnly = false;

	private FormFactory $formFactory;

	public function __construct(FormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	abstract protected function buildTypeFields(AppForm $form): void;

	/**
	 * @param array<string, mixed> $values
	 */
	abstract public function formSucceeded(AppForm $form, array $values): void;

	protected function createComponentForm(): AppForm
	{
		$form = $this->formFactory->create();
		$form->addHidden('type', 'cooperation');
		$this->addPerson($form);
		$this->addAddress($form);
		$this->buildTypeFields($form);
		$form->addSubmit('send', 'Save');
		if ($this->readOnly) {
			$form->setDisabled();
		}

		$form->onSuccess[] = [$this, 'formSucceeded'];

		return $form;
	}

	private function addPerson(AppForm $form): void
	{
		$person = $form->addContainer('person');
		$person->addText('title', 'Title');
		$person->addText('name', 'Name')->setRequired();
		if ($this->sk) {
			$form->addText('maiden_name', 'Maiden name')->setRequired();
		}

		$form->addText('birthday', 'Birthday')->setRequired();
	}

	private function addAddress(AppForm $form): void
	{
		$address = $form->addContainer('address');
		$address->addText('street', 'Street')->setRequired();
		$address->addText('city', 'City');
	}

}
PHP);
for ($i = 0; $i < $C; $i++) {
	$h1 = ($i * 7 + 1) % $H;
	$repoClass = 'Repo' . ($i % max(1, intdiv($M, 2)));
	$own = [];
	$nOwn = 2 + ($i % 4);
	for ($k = 0; $k < $nOwn; $k++) {
		$own[] = "\t\t" . $fieldKinds[($i + $k) % count($fieldKinds)]("c{$i}x{$k}");
	}

	$ownCode = str_replace('$c->', '$form->', implode("\n", $own));
	$names = array_map(fn ($k) => "c{$i}x{$k}", range(0, $nOwn - 1));
	$code = "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Forms;\n\nuse Gen\\Forms\\AppForm;\nuse Gen\\Forms\\FormFactory;\nuse Gen\\Model\\$repoClass;\n\nfinal class Coop{$i}Control extends BaseCooperationControl\n{\n\n\tprivate $repoClass \$repository;\n\n\tpublic function __construct(FormFactory \$formFactory, $repoClass \$repository)\n\t{\n\t\tparent::__construct(\$formFactory);\n\t\t\$this->repository = \$repository;\n\t}\n\n\tprotected function buildTypeFields(AppForm \$form): void\n\t{\n$ownCode\n\t\t\$extra = \$form->addContainer('extra');\n\t\t\$extra->addText('note', 'Note');\n\t\t" . helperCall($h1 % 4 === 2 ? ($h1 + 1) % $H : $h1, '$form', $helpersStatic, "k{$i}a") . "\n\t\tif (\$this->sk) {\n\t\t\t\$form->addText('c{$i}sk', 'SK');\n\t\t}\n\t}\n\n\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tpublic function formSucceeded(AppForm \$form, array \$values): void\n\t{\n\t\t\$this->repository->save((string) (\$values['c{$i}x0'] ?? ''));\n\t\t\$this->redirect('this');\n\t}\n\n}\n";
	w("$a/Control/Forms/Coop{$i}Control.php", $code);
	w("$a/Control/Forms/Coop{$i}ControlFactory.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Forms;\n\ninterface Coop{$i}ControlFactory\n{\n\n\tpublic function create(): Coop{$i}Control;\n\n}\n");
	$inputs = implode("\n\t", array_map(fn ($n) => "<div n:class=\"\$form[$n]->hasErrors() ? 'has-error'\">{label $n /}{input $n}</div>", $names));
	w(
		"$a/Control/Forms/templates/coop{$i}Control.latte",
		"{form form}\n\t{input type}\n\t<div n:class=\"'group', \$form[person][title]->hasErrors() ? 'has-error'\">{label person-title/}{input person-title}{inputError person-title}</div>\n\t<div n:class=\"\$form[person][name]->hasErrors() ? 'has-error'\">{label person-name/}{input person-name}</div>\n\t<div n:ifset=\"\$form[maiden_name]\" n:class=\"\$form[maiden_name]->hasErrors() ? 'has-error'\">{label maiden_name/}{input maiden_name}</div>\n\t<div n:class=\"\$form[birthday]->hasErrors() ? 'has-error'\">{label birthday/}{input birthday}</div>\n\t{input address-street}\n\t{input address-city}\n\t$inputs\n\t{input extra-note}\n\t<div n:ifset=\"\$form[c{$i}sk]\">{input c{$i}sk}</div>\n\t{input send}\n{/form}\n",
	);
}

// ---------------------------------------------------------------- grids
w("$a/Control/Grids/BaseGrid.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Control\Grids;

use Gen\Control\BaseControl;
use Gen\Forms\AppForm;

abstract class BaseGrid extends BaseControl
{

	/** @var array<callable(self): void> */
	public array $onReload = [];

	/** @var array<string, string> */
	protected array $columns = [];

	protected int $page = 1;

	public function handlePage(int $page): void
	{
		$this->page = $page;
		$this->redrawControl('rows');
	}

	public function handleReload(): void
	{
		$this->onReload($this);
	}

	protected function createComponentFilter(): AppForm
	{
		$form = new AppForm();
		$form->addText('q', 'Search');
		foreach ($this->columns as $name => $label) {
			$form->addCheckbox('show_' . $name, $label);
		}

		$form->addSubmit('filter', 'Filter');
		$form->onSuccess[] = function (AppForm $form, array $values): void {
			$this->page = 1;
			$this->redrawControl('rows');
		};

		return $form;
	}

	public function addColumn(string $name, string $label): self
	{
		$this->columns[$name] = $label;

		return $this;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	abstract protected function rows(): array;

	public function render(): void
	{
		$this->template->rows = $this->rows();
		$this->template->columns = $this->columns;
		$this->template->page = $this->page;
		parent::render();
	}

}
PHP);
for ($i = 0; $i < $G; $i++) {
	$repoClass = 'Repo' . ($i % max(1, intdiv($M, 2)));
	$cols = '';
	for ($k = 0; $k < 3 + $i % 4; $k++) {
		$cols .= "\t\t\$this->addColumn('c{$k}', 'Column {$k}');\n";
	}

	w("$a/Control/Grids/Grid{$i}Control.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Grids;\n\nuse Gen\\Model\\$repoClass;\n\nfinal class Grid{$i}Control extends BaseGrid\n{\n\n\tprivate $repoClass \$repository;\n\n\tpublic function __construct($repoClass \$repository)\n\t{\n\t\t\$this->repository = \$repository;\n$cols\t}\n\n\tprotected function rows(): array\n\t{\n\t\t\$rows = [];\n\t\tforeach (\$this->repository->findAll() as \$entity) {\n\t\t\t\$rows[] = ['c0' => \$entity->getName(), 'c1' => \$entity->getCode()];\n\t\t}\n\n\t\treturn \$rows;\n\t}\n\n\tpublic function handleDelete(int \$id): void\n\t{\n\t\t\$this->repository->delete(\$id);\n\t\t\$this->onReload(\$this);\n\t}\n\n}\n");
	w("$a/Control/Grids/Grid{$i}ControlFactory.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Grids;\n\ninterface Grid{$i}ControlFactory\n{\n\n\tpublic function create(): Grid{$i}Control;\n\n}\n");
	w("$a/Control/Grids/templates/grid{$i}Control.latte", "<div class=\"grid\">\n\t{form filter}\n\t\t{input q}\n\t\t{foreach \$columns as \$name => \$label}{input \"show_\$name\"}{/foreach}\n\t\t{input filter}\n\t{/form}\n\t<table n:snippet=\"rows\">\n\t\t<tr n:foreach=\"\$rows as \$row\">\n\t\t\t<td n:foreach=\"\$columns as \$name => \$label\">{\$row[\$name] ?? ''}</td>\n\t\t\t<td><a n:href=\"delete!, id: \$iterator->counter\" class=\"ajax\">x</a></td>\n\t\t</tr>\n\t</table>\n\t<a n:href=\"page!, page: \$page + 1\">next</a>\n</div>\n");
}

// ---------------------------------------------------------------- vendor data grid
// A data grid outside the analysed paths (lib/, scanned, so vendor code to the trace) building its inner form itself: a
// filter container with a control per column, values written from the remembered filter in loops and branches. It
// stands in for a vendor grid package; a real one is larger (translator, data sources, property access, magic
// accessors) and is read the same way. Each `DataGrid{i}Control` registers twelve columns with closures and reads the
// inner form in a local, so the trace runs the grid's vendor code.
w("$out/lib/datagrid/DataGrid.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendor\DataGrid;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;

class DataGrid extends Control
{

	/** @var array<string, Column> */
	protected array $columns = [];

	/** @var array<string, mixed> */
	protected array $filter = [];

	/** @var array<string, mixed> */
	protected array $defaultFilter = [];

	protected int $perPage = 20;

	protected bool $strict = false;

	/** @var array<callable(self): void> */
	public array $onFetchData = [];

	public function addColumnText(string $name, string $label): Column
	{
		$column = new Column($this, $name);
		$this->columns[$name] = $column;
		$control = $this->filters()->addText($name, $label);
		if (isset($this->defaultFilter[$name])) {
			$control->setDefaultValue($this->defaultFilter[$name]);
		}

		if ($this->strict) {
			$control->setRequired();
		}

		return $column;
	}

	public function filters(): Container
	{
		$form = $this->getForm();
		$filters = $form->getComponent('filters', false);
		if (!$filters instanceof Container) {
			$filters = $form->addContainer('filters');
		}

		return $filters;
	}

	public function getForm(): Form
	{
		$form = $this->getComponent('form');
		assert($form instanceof Form);

		return $form;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getActualFilter(): array
	{
		return $this->filter !== [] ? $this->filter : $this->defaultFilter;
	}

	public function applyFiltering(): void
	{
		$filter = $this->getActualFilter();
		$form = $this->getForm();
		if ($filter !== []) {
			$form->setDefaults(['filters' => $filter]);
			foreach ($filter as $name => $value) {
				$control = $this->filters()->getComponent($name, false);
				if ($control !== null && $value !== null) {
					$form['count']->setValue(1);
				} elseif ($this->strict) {
					$form['count']->setDisabled();
				}
			}
		}

		foreach ($this->columns as $column) {
			if ($column->isEditable()) {
				$form['count']->setValue(2);
			}
		}

		foreach ($this->onFetchData as $handler) {
			$handler($this);
		}
	}

	public function render(): void
	{
		$this->applyFiltering();
		$form = $this->getForm();
		$form['count']->setValue($this->perPage);
		if ($this->perPage > 50) {
			$form['count']->setDisabled();
		}
	}

	public function handleFilter(SubmitButton $button): void
	{
		$form = $button->getForm();
		assert($form instanceof Form);
		foreach ($form->getValues('array')['filters'] ?? [] as $name => $value) {
			if ($value !== '' && $value !== null) {
				$this->filter[$name] = $value;
			} else {
				unset($this->filter[$name]);
			}
		}
	}

	public function handleReset(SubmitButton $button): void
	{
		$this->filter = [];
		$form = $button->getForm();
		assert($form instanceof Form);
		$form->setValues(['filters' => $this->defaultFilter], true);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->setMethod(Form::GET);
		$buttons = $form->addContainer('buttons');
		$buttons->addSubmit('search')->onClick[] = [$this, 'handleFilter'];
		$buttons->addSubmit('reset')->onClick[] = [$this, 'handleReset'];
		$form->addSelect('count', 'Count', [10 => '10', 20 => '20', 50 => '50']);
		if ($this->strict) {
			$form['count']->setRequired();
		}

		return $form;
	}

}
PHP);
w("$out/lib/datagrid/Column.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendor\DataGrid;

use Nette\Forms\Controls\SelectBox;

class Column
{

	private DataGrid $grid;

	private string $name;

	/** @var callable|null */
	private $render = null;

	/** @var callable|null */
	private $editable = null;

	public function __construct(DataGrid $grid, string $name)
	{
		$this->grid = $grid;
		$this->name = $name;
	}

	public function setCustomRender(callable $render): self
	{
		$this->render = $render;

		return $this;
	}

	public function setEditableCallback(callable $editable): self
	{
		$this->editable = $editable;

		return $this;
	}

	public function isEditable(): bool
	{
		return $this->editable !== null;
	}

	/**
	 * @param array<int|string, string> $items
	 */
	public function setFilterSelect(array $items): self
	{
		$filters = $this->grid->filters();
		$filters->removeComponent($filters[$this->name]);
		$select = new SelectBox(null, $items);
		$filters->addComponent($select, $this->name);
		foreach ($items as $value => $_) {
			if ($value === '') {
				$select->setPrompt('-');
			}
		}

		return $this;
	}

}
PHP);
$DG = max(2, intdiv($G, 2));
for ($i = 0; $i < $DG; $i++) {
	$repoClass = 'Repo' . ($i % max(1, intdiv($M, 2)));
	$columns = '';
	for ($k = 0; $k < 12; $k++) {
		$columns .= "\t\t\$grid->addColumnText('c{$k}', 'Column {$k}')\n\t\t\t->setCustomRender(fn (\$row): string => (string) (\$row['c{$k}'] ?? ''))";
		if ($k % 3 === 0) {
			$columns .= "\n\t\t\t->setEditableCallback(function (\$id, \$value): void {\n\t\t\t\t\$this->repository->save((string) \$value);\n\t\t\t})";
		}

		if ($k % 4 === 1) {
			$columns .= "\n\t\t\t->setFilterSelect(['' => '', 'a' => 'A'] + \$this->states)";
		}

		$columns .= ";\n";
	}

	w("$a/Control/Grids/DataGrid{$i}Control.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Grids;\n\nuse Gen\\Model\\$repoClass;\nuse Nette\\Application\\UI\\Control;\nuse Vendor\\DataGrid\\DataGrid;\n\nfinal class DataGrid{$i}Control extends Control\n{\n\n\t/** @var array<string, string> */\n\tprivate array \$states = [];\n\n\tprivate $repoClass \$repository;\n\n\tpublic function __construct($repoClass \$repository)\n\t{\n\t\t\$this->repository = \$repository;\n\t}\n\n\tpublic function handleExport(): void\n\t{\n\t\t\$form = \$this['grid']->getForm();\n\t\t\$values = \$form->getValues('array');\n\t\t\$this->repository->save((string) json_encode(\$values));\n\t}\n\n\tprotected function createComponentGrid(): DataGrid\n\t{\n\t\t\$grid = new DataGrid();\n\t\t\$grid->onFetchData[] = function (DataGrid \$grid): void {\n\t\t\t\$this->states = array_map('strval', \$grid->getActualFilter());\n\t\t};\n$columns\t\t\$grid->render();\n\n\t\treturn \$grid;\n\t}\n\n}\n");
}

// ---------------------------------------------------------------- menu control
w("$a/Control/MenuControl.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control;\n\nfinal class MenuControl extends BaseControl\n{\n\n\t/** @var array<string, string> */\n\tpublic array \$items = [];\n\n\tpublic function render(): void\n\t{\n\t\t\$this->template->items = \$this->items;\n\t\tparent::render();\n\t}\n\n}\n");
w("$a/Control/templates/menuControl.latte", "<ul>{foreach \$items as \$link => \$label}<li><a n:href=\"\$link\">{\$label}</a></li>{/foreach}</ul>\n");

// ---------------------------------------------------------------- models
$types = ['string', 'int', 'bool', '?string', 'float'];
$repoCount = max(1, intdiv($M, 2));
for ($i = 0; $i < $M; $i++) {
	if ($i < $repoCount) {
		$e = "Entity$i";
		$code = "<?php declare(strict_types = 1);\n\nnamespace Gen\\Model;\n\nclass Repo$i\n{\n\n\t/** @var array<int, $e> */\n\tprivate array \$items = [];\n\n\tprivate ?Repo" . (($i + 1) % $repoCount) . " \$next = null;\n\n";
		$code .= "\t/**\n\t * @return list<$e>\n\t */\n\tpublic function findAll(): array\n\t{\n\t\treturn array_values(\$this->items);\n\t}\n\n";
		$code .= "\tpublic function find(int \$id): ?$e\n\t{\n\t\treturn \$this->items[\$id] ?? null;\n\t}\n\n";
		$code .= "\tpublic function save(string \$name): $e\n\t{\n\t\t\$entity = new $e();\n\t\t\$entity->setName(\$name);\n\t\t\$this->items[] = \$entity;\n\n\t\treturn \$entity;\n\t}\n\n";
		$code .= "\tpublic function delete(int \$id): void\n\t{\n\t\tunset(\$this->items[\$id]);\n\t}\n\n\tpublic function defaultName(): string\n\t{\n\t\treturn 'default';\n\t}\n\n";
		for ($k = 0; $k < 20; $k++) {
			$code .= "\t/**\n\t * @return list<$e>\n\t */\n\tpublic function findBy$k(" . ($k % 2 ? 'int $limit = 10' : 'string $q = \'\'') . "): array\n\t{\n\t\t\$out = [];\n\t\tforeach (\$this->items as \$item) {\n\t\t\tif (" . ($k % 2 ? 'count($out) < $limit' : "\$q === '' || strpos(\$item->getName(), \$q) !== false") . ") {\n\t\t\t\t\$out[] = \$item;\n\t\t\t}\n\t\t}\n\n\t\treturn \$this->next !== null && \$out === [] ? [] : \$out;\n\t}\n\n";
		}

		$code .= "}\n";
		w("$a/Model/Repo$i.php", $code);
	} else {
		$j = $i - $repoCount;
		$code = "<?php declare(strict_types = 1);\n\nnamespace Gen\\Model;\n\nclass Entity$j\n{\n\n\tprivate string \$name = '';\n\n\tprivate string \$code = '';\n\n";
		$props = [];
		for ($k = 0; $k < 11; $k++) {
			$t = $types[($j + $k) % count($types)];
			$default = ['string' => "''", 'int' => '0', 'bool' => 'false', '?string' => 'null', 'float' => '0.0'][$t];
			$code .= "\tprivate $t \$p$k = $default;\n\n";
			$props[$k] = $t;
		}

		$code .= "\tpublic function getName(): string\n\t{\n\t\treturn \$this->name;\n\t}\n\n\tpublic function setName(string \$name): void\n\t{\n\t\t\$this->name = \$name;\n\t}\n\n\tpublic function getCode(): string\n\t{\n\t\treturn \$this->code !== '' ? \$this->code : strtoupper(substr(\$this->name, 0, 3));\n\t}\n\n";
		foreach ($props as $k => $t) {
			$code .= "\tpublic function getP$k(): $t\n\t{\n\t\treturn \$this->p$k;\n\t}\n\n\tpublic function setP$k($t \$value): self\n\t{\n\t\t\$this->p$k = \$value;\n\n\t\treturn \$this;\n\t}\n\n";
		}

		$code .= "}\n";
		w("$a/Model/Entity$j.php", $code);
	}
}

// ---------------------------------------------------------------- presenters
w("$a/Presenters/BasePresenter.php", <<<'PHP'
<?php declare(strict_types = 1);

namespace Gen\Presenters;

use Gen\Control\MenuControl;
use Nette\Application\UI\Presenter;

abstract class BasePresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn() && $this->getAction() !== 'default') {
			$this->redirect('Sign:in');
		}
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->appName = 'Generated';
		$this->template->year = (int) date('Y');
	}

	protected function createComponentMenu(): MenuControl
	{
		$menu = new MenuControl();
		$menu->items = ['default' => 'Home', 'edit' => 'Edit'];

		return $menu;
	}

	public function handleLogout(): void
	{
		$this->getUser()->logout();
		$this->redirect('this');
	}

}
PHP);
@mkdir("$a/Presenters/templates", 0777, true);
w("$a/Presenters/templates/@layout.latte", "<!DOCTYPE html>\n<html>\n<head><title>{\$appName} {ifset title}{include title|stripHtml}{/ifset}</title></head>\n<body>\n\t{control menu}\n\t<div n:foreach=\"\$flashes as \$flash\" class=\"flash {\$flash->type}\">{\$flash->message}</div>\n\t{include content}\n\t<footer>{\$year}</footer>\n</body>\n</html>\n");
for ($i = 0; $i < $P; $i++) {
	$g = $i % max(1, $G);
	$f1 = ($i * 3) % max(1, $F);
	$f2 = ($i * 5 + 1) % max(1, $F);
	if ($f2 === $f1) {
		$f2 = ($f1 + 1) % max(1, $F);
	}
	$repoClass = 'Repo' . ($i % $repoCount);
	$hl = ($i * 13) % $H;
	$code = "<?php declare(strict_types = 1);\n\nnamespace Gen\\Presenters;\n\nuse Gen\\Control\\Forms\\Form{$f1}Control;\nuse Gen\\Control\\Forms\\Form{$f1}ControlFactory;\nuse Gen\\Control\\Forms\\Form{$f2}Control;\nuse Gen\\Control\\Forms\\Form{$f2}ControlFactory;\nuse Gen\\Control\\Grids\\Grid{$g}Control;\nuse Gen\\Control\\Grids\\Grid{$g}ControlFactory;\nuse Gen\\Forms\\AppForm;\nuse Gen\\Model\\$repoClass;\n\nfinal class P{$i}Presenter extends BasePresenter\n{\n\n\t/** @inject */\n\tpublic Grid{$g}ControlFactory \$gridFactory;\n\n\t/** @inject */\n\tpublic Form{$f1}ControlFactory \$editFactory;\n\n\t/** @inject */\n\tpublic Form{$f2}ControlFactory \$createFactory;\n\n\tprivate $repoClass \$repository;\n\n\tprivate ?int \$id = null;\n\n\tpublic function __construct($repoClass \$repository)\n\t{\n\t\tparent::__construct();\n\t\t\$this->repository = \$repository;\n\t}\n\n";
	$code .= "\tpublic function renderDefault(string \$q = ''): void\n\t{\n\t\t\$this->template->items = \$this->repository->findBy0(\$q);\n\t\t\$this->template->q = \$q;\n\t}\n\n";
	$code .= "\tpublic function actionEdit(int \$id): void\n\t{\n\t\t\$entity = \$this->repository->find(\$id);\n\t\tif (\$entity === null) {\n\t\t\t\$this->error('Not found');\n\t\t}\n\n\t\t\$this->id = \$id;\n\t\t\$this['edit']->extended = \$id > 10;\n\t\t\$this['edit']['form']->setDefaults(['f{$f1}x0' => \$entity->getName()]);\n\t}\n\n";
	$code .= "\tpublic function renderEdit(int \$id): void\n\t{\n\t\t\$this->template->entity = \$this->repository->find(\$id);\n\t}\n\n";
	$code .= "\tpublic function renderDetail(int \$id): void\n\t{\n\t\t\$entity = \$this->repository->find(\$id);\n\t\tif (\$entity === null) {\n\t\t\t\$this->redirect('default');\n\t\t}\n\n\t\t\$this->template->entity = \$entity;\n\t\t\$this->template->related = \$this->repository->findBy1(5);\n\t\tif (\$this->isAjax()) {\n\t\t\t\$this->redrawControl('detail');\n\t\t}\n\t}\n\n";
	$code .= "\tpublic function handleDelete(int \$id): void\n\t{\n\t\t\$this->repository->delete(\$id);\n\t\t\$this->flashMessage('Deleted');\n\t\t\$this->redirect('default');\n\t}\n\n";
	if ($i % 2 === 0) {
		$code .= "\tpublic function handleToggle(int \$id): void\n\t{\n\t\t\$this->template->toggled = \$id;\n\t\t\$this->redrawControl('items');\n\t}\n\n";
	}

	$code .= "\tprotected function createComponentGrid(): Grid{$g}Control\n\t{\n\t\t\$grid = \$this->gridFactory->create();\n\t\t\$grid->onReload[] = function (): void {\n\t\t\t\$this->redrawControl('grid');\n\t\t};\n\n\t\treturn \$grid;\n\t}\n\n";
	$code .= "\tprotected function createComponentEdit(): Form{$f1}Control\n\t{\n\t\treturn \$this->editFactory->create();\n\t}\n\n";
	$code .= "\tprotected function createComponentCreate(): Form{$f2}Control\n\t{\n\t\t\$control = \$this->createFactory->create();\n\t\t\$control->extended = true;\n\n\t\treturn \$control;\n\t}\n\n";
	$code .= "\tprotected function createComponentSearchForm(): AppForm\n\t{\n\t\t\$form = new AppForm();\n\t\t\$form->addText('q', 'Search')->setDefaultValue(\$this->getParameter('q'));\n\t\tif (\$this->getAction() === 'default') {\n\t\t\t\$form->addSelect('order', 'Order', ['asc' => 'Asc', 'desc' => 'Desc']);\n\t\t}\n\n\t\t" . helperCall($hl % 4 === 2 ? ($hl + 1) % $H : $hl, '$form', $helpersStatic, "s{$i}") . "\n\t\t\$form->addSubmit('search', 'Search');\n\t\t\$form->onSuccess[] = [\$this, 'searchSucceeded'];\n\n\t\treturn \$form;\n\t}\n\n";
	$code .= "\t/**\n\t * @param array<string, mixed> \$values\n\t */\n\tpublic function searchSucceeded(AppForm \$form, array \$values): void\n\t{\n\t\t\$q = (string) \$values['q'];\n\t\tif (isset(\$form['order'])) {\n\t\t\t\$q .= ':' . \$form['order']->getValue();\n\t\t}\n\n\t\t\$this->redirect('default', ['q' => \$q]);\n\t}\n\n}\n";
	w("$a/Presenters/P{$i}Presenter.php", $code);
	$tdir = "$a/Presenters/templates/P$i";
	w("$tdir/default.latte", "{block title}List $i{/block}\n{block content}\n\t{form searchForm}\n\t\t{input q}\n\t\t{ifset \$form['order']}{input order}{/ifset}\n\t\t{input search}\n\t{/form}\n\t<ul n:snippet=\"items\">\n\t\t<li n:foreach=\"\$items as \$item\">{\$item->getName()} <a n:href=\"edit, id: \$iterator->counter\">edit</a> <a n:href=\"delete!, id: \$iterator->counter\">x</a></li>\n\t</ul>\n\t{snippet grid}{control grid}{/snippet}\n\t{control create}\n{/block}\n");
	w("$tdir/edit.latte", "{block content}\n\t<h1>Edit {\$entity?->getName()}</h1>\n\t{control edit}\n{/block}\n");
	w("$tdir/detail.latte", "{block content}\n\t<div n:snippet=\"detail\">\n\t\t<h1>{\$entity->getName()}</h1>\n\t\t<p>{\$entity->getCode()}</p>\n\t\t<ul><li n:foreach=\"\$related as \$r\">{\$r->getName()}</li></ul>\n\t</div>\n{/block}\n");
}

// ---------------------------------------------------------------- legacy scripts
for ($i = 0; $i < $L; $i++) {
	$h = ($i * 17) % $H;
	$repoClass = 'Repo' . ($i % $repoCount);
	$withForm = $i % 3 !== 2;
	$code = "<?php declare(strict_types = 1);\n\nuse Gen\\Forms\\AppForm;\nuse Gen\\Model\\$repoClass;\n\n/** @var $repoClass \$repository */\n\$repository = \$GLOBALS['container']->getByType($repoClass::class);\n\$id = (int) (\$_GET['id'] ?? 0);\n\$entity = \$repository->find(\$id);\n\nfunction legacy{$i}_format(string \$s): string\n{\n\treturn htmlspecialchars(\$s);\n}\n\n";
	if ($withForm) {
		$code .= "\$form = new AppForm();\n\$form->addText('name', 'Name')->setRequired();\n\$form->addEmail('email');\n" . helperCall($h % 4 === 2 ? ($h + 1) % $H : $h, '$form', $helpersStatic, "l{$i}") . "\nif (\$entity !== null) {\n\t\$form->addHidden('id', (string) \$id);\n\t\$form->setDefaults(['name' => \$entity->getName()]);\n}\n\n\$form->addSubmit('save', 'Save');\nif (\$form->isSuccess()) {\n\t\$values = \$form->getValues('array');\n\t\$repository->save((string) \$values['name']);\n\tif (isset(\$form['id'])) {\n\t\techo legacy{$i}_format((string) \$form['id']->getValue());\n\t}\n\n\theader('Location: ?saved=1');\n\texit;\n}\n\necho \$form;\n";
	} else {
		$code .= "foreach (\$repository->findBy0('') as \$row) {\n\techo '<p>' . legacy{$i}_format(\$row->getName()) . '</p>';\n}\n";
	}

	w("$out/scripts/legacy$i.php", $code);
}

// ---------------------------------------------------------------- legacy scripts reading a form a control's method builds
// The control comes from a generated factory the scripts take from the DI container their bootstrap defines.
$SV = max(2, intdiv($L, 4));
w("$out/scripts/bootstrap.php", "<?php declare(strict_types = 1);\n\n/** @var array{app: \\Nette\\DI\\Container} \$loaded */\n\$loaded = require __DIR__ . '/../container-loader.php';\n\$container = \$loaded['app'];\n");
for ($k = 0; $k < $SV; $k++) {
	$fields = [];
	$reads = [];
	for ($f = 0; $f < 30; $f++) {
		switch ($f % 3) {
			case 0:
				$fields[] = "\t\t\$form->addText('t{$k}x$f', 'Text $f')\n\t\t\t->setHtmlAttribute('class', 'wide')\n\t\t\t->setRequired('Fill text $f.');";
				$reads[] = "<td><?php echo \$form['t{$k}x$f']->getControlPart(); ?></td><td><?php echo \$form['t{$k}x$f']->getLabelPart()->addClass('title'); ?></td>";
				break;
			case 1:
				$fields[] = "\t\t\$form->addCheckbox('c{$k}x$f', 'Flag $f')\n\t\t\t->addCondition(\$form::Equal, true)\n\t\t\t->toggle('box-$f');";
				$reads[] = "<td><?php echo \$form['c{$k}x$f']->control; ?></td>";
				break;
			default:
				$fields[] = "\t\t\$form->addSelect('s{$k}x$f', 'Pick $f')\n\t\t\t->setPrompt('-')\n\t\t\t->addConditionOn(\$form['c{$k}x" . ($f - 1) . "'], \$form::Equal, true)\n\t\t\t->setRequired('Pick $f.');";
				$reads[] = "<?php \$form['s{$k}x$f']->setItems(['a' => 'A', 'b' => 'B']); ?>";
		}
	}

	w("$a/Control/Scripts/Edit{$k}Control.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Scripts;\n\nuse Gen\\Forms\\AppForm;\nuse Gen\\Forms\\FormFactory;\nuse Nette\\Application\\UI\\Control;\n\nfinal class Edit{$k}Control extends Control\n{\n\n\tprivate FormFactory \$formFactory;\n\n\tpublic function __construct(FormFactory \$formFactory)\n\t{\n\t\t\$this->formFactory = \$formFactory;\n\t}\n\n\tpublic function createForm(?int \$id): AppForm\n\t{\n\t\t\$form = \$this->formFactory->create();\n\t\t\$form->addHidden('id', \$id === null ? null : (string) \$id);\n\t\t\$form->addHidden('action', \$id === null ? 'add' : 'edit');\n" . implode("\n", $fields) . "\n\t\tif (\$id !== null) {\n\t\t\t\$form->addSubmit('delete', 'Delete');\n\t\t}\n\n\t\t\$form->addSubmit('save', 'Save');\n\n\t\treturn \$form;\n\t}\n\n}\n");
	w("$a/Control/Scripts/Edit{$k}ControlFactory.php", "<?php declare(strict_types = 1);\n\nnamespace Gen\\Control\\Scripts;\n\ninterface Edit{$k}ControlFactory\n{\n\n\tpublic function create(): Edit{$k}Control;\n\n}\n");
	w("$out/scripts/service$k.php", "<?php declare(strict_types = 1);\n\nuse Gen\\Control\\Scripts\\Edit{$k}ControlFactory;\n\nrequire_once __DIR__ . '/bootstrap.php';\n\n/**\n * Dependencies from bootstrap\n *\n * @var \\Nette\\DI\\Container \$container\n */\n\n/** @var Edit{$k}ControlFactory \$editFactory */\n\$editFactory = \$container->getByType(Edit{$k}ControlFactory::class);\n\$form = \$editFactory->create()\n\t->createForm(isset(\$_GET['id']) ? (int) \$_GET['id'] : null);\n\nif (\$form->isSuccess()) {\n\t\$values = \$form->getValues('array');\n\techo htmlspecialchars((string) \$values['t{$k}x0']);\n\texit;\n}\n\n\$form->render('begin');\n?>\n<table>\n<tr>" . implode("\n", $reads) . "</tr>\n</table>\n<?php\necho \$form['action']->getControl();\necho \$form['save']->getControl();\n\$form->render('end');\n");
}

// ---------------------------------------------------------------- DI container loader
$services = ["- Gen\\Forms\\FormFactory", "presenterFactory: Nette\\Application\\PresenterFactory\n\t\tsetup:\n\t\t\t- setMapping([Gen: 'Gen\\Presenters\\*Presenter'])"];
$neon = "services:\n\thttp.request: Nette\\Http\\Request(Nette\\Http\\UrlScript('http://localhost/'))\n\thttp.response: Nette\\Http\\Response\n\t- Gen\\Forms\\FormFactory\n\tpresenterFactory:\n\t\tfactory: Nette\\Application\\PresenterFactory\n\t\tsetup:\n\t\t\t- setMapping(['*': 'Gen\\Presenters\\*Presenter'])\n";
for ($i = 0; $i < $repoCount; $i++) {
	$neon .= "\t- Gen\\Model\\Repo$i\n";
}

for ($i = 0; $i < $G; $i++) {
	$neon .= "\t- implement: Gen\\Control\\Grids\\Grid{$i}ControlFactory\n";
}

for ($i = 0; $i < $F; $i++) {
	$neon .= "\t- implement: Gen\\Control\\Forms\\Form{$i}ControlFactory\n";
}

for ($i = 0; $i < $DG; $i++) {
	$neon .= "\t- Gen\\Control\\Grids\\DataGrid{$i}Control\n";
}

for ($i = 0; $i < $C; $i++) {
	$neon .= "\t- implement: Gen\\Control\\Forms\\Coop{$i}ControlFactory\n";
}

for ($k = 0; $k < $SV; $k++) {
	$neon .= "\t- implement: Gen\\Control\\Scripts\\Edit{$k}ControlFactory\n";
}

for ($i = 0; $i < $P; $i++) {
	$neon .= "\t- factory: Gen\\Presenters\\P{$i}Presenter\n\t  inject: true\n";
}

w("$out/config/services.neon", $neon);
w("$out/container-loader.php", <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (strncmp($class, 'Gen\\', 4) === 0) {
		$file = __DIR__ . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
		if (is_file($file)) {
			require $file;
		}
	}
});

$loader = new Nette\DI\ContainerLoader(__DIR__ . '/temp/di', true);
$class = $loader->load(static function (Nette\DI\Compiler $compiler): void {
	$compiler->addExtension('di', new Nette\DI\Extensions\DIExtension(false));
	$compiler->addExtension('inject', new Nette\DI\Extensions\InjectExtension());
	$compiler->addExtension('latte', new Nette\Bridges\ApplicationDI\LatteExtension(__DIR__ . '/temp/latte', false));
	$compiler->loadConfig(__DIR__ . '/config/services.neon');
}, 'gen');

return ['app' => new $class()];
PHP);

// ---------------------------------------------------------------- phpstan config
w("$out/phpstan.neon", <<<NEON
includes:
	- $lib/vendor/phpstan/phpstan/conf/bleedingEdge.neon
	- $lib/tests/extension.neon
	- $lib/config/dic-dead-code.neon
	- $lib/config/dead-code.neon

parameters:
	phpVersion: 80400
	level: 8
	projectType: closed
	netteComponentModelDynamicReturnType: false
	netteFormContainerValuesDynamicReturnType: false
	orisai:
		nette:
			forms:
				defaultContainerClass: Gen\\Forms\\AppContainer
			dic:
				containerLoader: %currentWorkingDirectory%/container-loader.php
			latte:
				enabled: true
				discovery:
					enabled: true
					formulas:
						Gen\\Control\\BaseControl: dirname-templates-lcfirst
				templateFactoryContainerLoader: %currentWorkingDirectory%/container-loader.php
	fileExtensions: [php, latte]
	tmpDir: %currentWorkingDirectory%/var/%env.VARIANT%
	paths:
		- app
		- scripts
	scanDirectories:
		- lib
	reportUnmatchedIgnoredErrors: false
NEON);

echo "generated: presenters=$P formControls=$F grids=$G scripts=$L models=$M\n";
