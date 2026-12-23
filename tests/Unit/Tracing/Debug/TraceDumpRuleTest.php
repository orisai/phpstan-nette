<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Debug;

use ArrayObject;
use Latte\Engine;
use Nette\Bridges\ApplicationLatte\Template;
use OriPhpstan\Nette\Component\Tracing\ComponentTreeTraceDomain;
use OriPhpstan\Nette\Forms\Tracing\FieldRecord;
use OriPhpstan\Nette\Forms\Tracing\FormsTraceDomain;
use OriPhpstan\Nette\Forms\Tracing\FormsTraceState;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\Tracing\LatteTraceDomain;
use OriPhpstan\Nette\Latte\Bridge\Tracing\LatteTraceLabeller;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRegistry;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateTraceState;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Debug\TraceDump;
use OriPhpstan\Trace\Debug\TraceDumpRule;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function implode;

/**
 * What dumpTrace() tells of the objects a value holds: where each came from, what happened to it on the paths reaching
 * the dump, and where the trace lost sight of it.
 *
 * @extends RuleTestCase<TraceDumpRule>
 */
final class TraceDumpRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FIXTURES = __DIR__ . '/../../../Fixtures/Tracing/Debug';

	private const NS = 'Tests\\OriPhpstan\\Nette\\Fixtures\\Tracing\\Debug\\';

	protected function getRule(): Rule
	{
		return new TraceDumpRule($this->dump());
	}

	// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
	// A fluent builder of no domain: each call with the paths it is on, a call made in a helper, a value of a parameter, of a property, and a call the trace does not follow.
	public function testAQueryBuilderShowsItsCallsWithTheirCertainty(): void
	{
		$this->analyse(
			[self::FIXTURES . '/QueryBuilding.php'],
			[
				[
					self::text(
						'dumpTrace($qb):',
						'Origin: created at line 17 (' . self::NS . 'QueryBuilder)',
						'Events:',
						'  line 18: $qb->select(\'a\') -> entered ' . self::NS . 'QueryBuilder::select(); on every path',
						'  line 20: $qb->where(\'x\') -> entered ' . self::NS . 'QueryBuilder::where(); only when `$onlyActive`',
						'  line 24: $qb->orderBy($column) -> entered ' . self::NS . 'QueryBuilder::orderBy(); only in a loop (body at line 24), zero or more times',
						'Knowledge lost: nowhere',
					),
					27,
				],
				[
					self::text(
						'dumpTrace($qb):',
						'Origin: arrived as parameter #1 $qb of ' . self::NS . 'QueryBuilding::arrived()',
						'Events:',
						'  line 34: handed to `$this->filter($qb, $flag)` -> entered ' . self::NS . 'QueryBuilding::filter(); on every path',
						'  line 65: $qb->where(\'flagged\') -> entered ' . self::NS . 'QueryBuilder::where(); only when `$flag` (in ' . self::NS . 'QueryBuilding::filter())',
						'  line 67: $qb->orderBy(\'b\') -> entered ' . self::NS . 'QueryBuilder::orderBy(); only when not `$flag` (in ' . self::NS . 'QueryBuilding::filter())',
						'  line 35: handed to `unknownFunction($qb)` -> not followed (the callee is not resolved: no such method or function, a dynamic name or a receiver of unknown class); on every path',
						'Knowledge lost:',
						'  line 35: handed to `unknownFunction($qb)`: what it does is not known; on every path',
					),
					36,
				],
				[
					self::text(
						'dumpTrace($qb):',
						'Origin: read from property ' . self::NS . 'QueryBuilding::$stored, what was stored there before is not traced',
						'Events:',
						'  line 42: $qb->where(\'stored\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path',
						'Knowledge lost: nowhere',
					),
					43,
				],
				[
					self::text(
						'dumpTrace($qb):',
						'Origin: created at line 52 (' . self::NS . 'QueryBuilder); or an object of unknown origin',
						'Events:',
						'  line 58: $qb->select(\'b\') -> not followed (the callee is not resolved: no such method or function, a dynamic name or a receiver of unknown class); on every path',
						'Knowledge lost:',
						'  line 58: $qb->select(\'b\'): what it does is not known; on every path',
					),
					59,
				],
			],
		);
	}

	/**
	 * A form built in branches, a helper, a loop, a stored callback and an unread hand-over; a replicator whose vendor
	 * body a model replaces; a control a vendor call returned.
	 */
	public function testAFormShowsWhatHappenedToIt(): void
	{
		$this->analyse(
			[self::FIXTURES . '/Forms/FormBuilding.php'],
			[
				[
					self::text(
						'dumpTrace($form) in the forms trace:',
						'Origin: created at line 20 (Nette\\Forms\\Form)',
						'Events:',
						'  line 21: $form->addText(\'name\', \'Name\') [adds child \'name\' (TextInput)] -> modelled by the domain: Nette\\Forms\\Container::addText(); on every path',
						'  line 23: $form->addEmail(\'email\') [adds child \'email\' (TextInput)] -> modelled by the domain: Nette\\Forms\\Container::addEmail(); only when `$withEmail`',
						'  line 25: $form->addHidden(\'email\') [adds child \'email\' (HiddenField)] -> modelled by the domain: Nette\\Forms\\Container::addHidden(); only when not `$withEmail`',
						'  line 28: handed to `$this->addAddress($form)` -> entered ' . self::NS . 'Forms\\FormBuilding::addAddress(); on every path',
						'  line 64: $form->addContainer(\'address\') [adds container \'address\'] -> modelled by the domain: Nette\\Forms\\Container::addContainer(); on every path (in ' . self::NS . 'Forms\\FormBuilding::addAddress())',
						'  line 30: $form->addCheckbox($flag) -> modelled by the domain: Nette\\Forms\\Container::addCheckbox(); only in a loop (body at line 30), zero or more times',
						'  line 36: handed to `$extend($form)` -> runs the callables the trace knows the value to be; on every path',
						'  line 34: $form->addText(\'late\') [adds child \'late\' (TextInput)] -> modelled by the domain: Nette\\Forms\\Container::addText(); on every path (in ' . self::NS . 'Forms\\FormBuilding::{closure}())',
						'  line 37: writes `$form->onSuccess[]`; on every path',
						'  line 43: $form->addComponent($rows, \'rows\') [attaches child \'rows\'] -> modelled by the domain: Nette\\Forms\\Container::addComponent(); on every path',
						'  line 45: handed to `$this->configurator->configure($form)` -> not followed (its body cannot be read; an override the trace does not read may run); on every path',
						'Knowledge lost:',
						'  line 30: $form->addCheckbox($flag) opens the answer: a child is added under a name that is not a literal; only in a loop (body at line 30), zero or more times',
						'  line 45: handed to `$this->configurator->configure($form)`: what it does is not known, and it opens the answer: the container is handed to code the trace does not read; on every path',
						'Open at the call:',
						'  a child is added under a name that is not a literal',
						'  the container is handed to code the trace does not read',
					),
					46,
				],
				[
					self::text(
						'dumpTrace($rows) in the forms trace:',
						'Origin: created at line 40 (Kdyby\\Replicator\\Container)',
						'Events:',
						'  line 43: handed to `$form->addComponent($rows, \'rows\')` [attaches child \'rows\'] -> modelled by the domain: Nette\\Forms\\Container::addComponent(); on every path',
						'  line 44: $rows->createOne() -> modelled by KdybyReplicatorContainer.php: Kdyby\\Replicator\\Container::createOne(); on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					47,
				],
				[
					self::text(
						'dumpTrace($form):',
						'Origin: arrived as parameter #1 $form of ' . self::NS . 'Forms\\FormBuilding::given()',
						'Events:',
						'  line 54: $form->addText(\'given\') [adds child \'given\' (TextInput)] -> vendor, not read by the dump: Nette\\Forms\\Container::addText(); on every path',
						'  line 57: $form->offsetGet(\'given\') -> vendor, not read by the dump: Nette\\Forms\\Container::offsetGet(); on every path',
						'  line 57: $form->removeComponent($form[\'given\']) [removes child \'given\'] -> vendor, not read by the dump: Nette\\ComponentModel\\Container::removeComponent(); on every path',
						'Knowledge lost: nowhere',
					),
					58,
				],
				[
					self::text(
						'dumpTrace($input):',
						'Origin: returned by `$form->addText(\'given\')` at line 54, whose body the trace did not read',
						'Events:',
						'  line 55: $input->setDefaultValue(5) [writes value int] -> vendor, not read by the dump: Nette\\Forms\\Controls\\BaseControl::setDefaultValue(); on every path',
						'  line 56: $input->setRequired() [sets required] -> vendor, not read by the dump: Nette\\Forms\\Controls\\BaseControl::setRequired(); on every path',
						'Knowledge lost: nowhere',
					),
					59,
				],
			],
		);
	}

	/** A file-level script exposing its form to an include the trace does not read. */
	public function testAnIncludeExposesTheFormOfAScript(): void
	{
		$this->analyse(
			[self::FIXTURES . '/Forms/script.php'],
			[
				[
					self::text(
						'dumpTrace($form) in the forms trace:',
						'Origin: created at line 6 (Nette\\Forms\\Form); or an object of unknown origin',
						'Events:',
						'  line 7: $form->addText(\'name\') [adds child \'name\' (TextInput)] -> modelled by the domain: Nette\\Forms\\Container::addText(); on every path',
						'Knowledge lost:',
						'  line 8: opens the answer: the container is handed to code the trace does not read; on every path',
						'  line 8: exposed to code the trace does not read: `include $_SERVER[\'DOCUMENT_ROOT\'] . \'/bootstrap.php\';`; on every path',
						'Open at the call:',
						'  the container is handed to code the trace does not read',
					),
					9,
				],
			],
		);
	}

	/** A function's form whose control holds items and a value the trace does not know. */
	public function testAFunctionShowsWhyTheAnswerForAControlIsOpen(): void
	{
		$this->analyse([self::FIXTURES . '/Forms/fields.php'], [
			[
				self::text(
					'dumpTrace($form) in the forms trace:',
					'Origin: created at line 14 (Nette\\Forms\\Form)',
					'Events:',
					'  line 15: $form->addSelect(\'pick\', \'Pick\', $items) [adds child \'pick\' (SelectBox)] -> modelled by the domain: Nette\\Forms\\Container::addSelect(); on every path',
					'Knowledge lost: nowhere',
					'Open at the call: no',
				),
				17,
			],
			[
				self::text(
					'dumpTrace($select) in the forms trace:',
					'Origin: returned by `$form->addSelect(\'pick\', \'Pick\', $items)` at line 15, as the domain answers it',
					'Events:',
					'  line 16: $select->setDefaultValue($value) [writes value of an expression] -> modelled by the domain: Nette\\Forms\\Controls\\BaseControl::setDefaultValue(); on every path',
					'Knowledge lost:',
					'  line 16: $select->setDefaultValue($value) opens the answer: a value written to it is not known; on every path',
					'Open at the call:',
					'  a value written to it is not known',
				),
				18,
			],
		]);
	}

	/** A plain component-model container, no form, in the component tree's own trace: its model answers each call. */
	public function testAComponentShowsItsChildrenAttachedAndRemoved(): void
	{
		$this->analyse(
			[self::FIXTURES . '/PanelBuilding.php'],
			[
				[
					self::text(
						'dumpTrace($panel) in the component tree trace:',
						'Origin: created at line 12 (' . self::NS . 'Panel)',
						'Events:',
						'  line 13: $panel->addComponent(new Panel(), \'header\') [attaches child \'header\'] -> modelled by the domain: Nette\\ComponentModel\\Container::addComponent(); on every path',
						'  line 15: $panel->addComponent(new Panel(), \'footer\') [attaches child \'footer\'] -> modelled by the domain: Nette\\ComponentModel\\Container::addComponent(); only when `$withFooter`',
						'  line 18: $panel->getComponent(\'header\') [reads child \'header\'] -> modelled by the domain: Nette\\ComponentModel\\Container::getComponent(); on every path',
						'  line 18: $panel->removeComponent($panel->getComponent(\'header\')) [removes child \'header\'] -> modelled by the domain: Nette\\ComponentModel\\Container::removeComponent(); on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					19,
				],
			],
		);
	}

	/** A script and a function, the latter adding a child under a name that is not a literal. */
	public function testAFunctionShowsWhyTheAnswerForAComponentIsOpen(): void
	{
		$this->analyse([self::FIXTURES . '/panels.php'], [
			[
				self::text(
					'dumpTrace($panel) in the component tree trace:',
					'Origin: created at line 7 (' . self::NS . 'Panel)',
					'Events:',
					'  line 8: $panel->addComponent(new Panel(), \'body\') [attaches child \'body\'] -> modelled by the domain: Nette\\ComponentModel\\Container::addComponent(); on every path',
					'Knowledge lost: nowhere',
					'Open at the call: no',
				),
				9,
			],
			[
				self::text(
					'dumpTrace($panel) in the component tree trace:',
					'Origin: created at line 13 (' . self::NS . 'Panel)',
					'Events:',
					'  line 14: $panel->addComponent(new Panel(), $name) [attaches a child] -> modelled by the domain: Nette\\ComponentModel\\Container::addComponent(); on every path',
					'Knowledge lost:',
					'  line 14: $panel->addComponent(new Panel(), $name) opens the answer: a child is added under a name that is not a literal; on every path',
					'Open at the call:',
					'  a child is added under a name that is not a literal',
				),
				15,
			],
		]);
	}

	/** A presenter's own template and one it creates: the file, filters, functions and variables, a render, and a name that is not a literal. */
	public function testATemplateShowsWhatWasRegisteredOnIt(): void
	{
		$this->analyse(
			[self::FIXTURES . '/Latte/ShowPresenter.php'],
			[
				[
					self::text(
						'dumpTrace($template) in the Latte trace:',
						'Origin: named by the domain for `$this->template` at line 16',
						'Events:',
						'  line 17: $template->setFile(__DIR__ . \'/show.latte\') [sets file \'show.latte\'] -> runs no body the trace reads; on every path',
						'  line 18: $template->addFilter(\'upper\', static fn(string $text): strin… [registers filter \'upper\'] -> runs no body the trace reads; on every path',
						'  line 20: writes `$template->footer`; only when `$withFooter`',
						'  line 23: $template->addFunction($name, static fn(): string => \'dynami… [registers a function under a name that is not a literal] -> runs no body the trace reads; on every path',
						'Knowledge lost:',
						'  line 23: opens the answer: its functions are not known: one is registered under a name that is not a literal, in ' . self::NS . 'Latte\\ShowPresenter::renderDefault(); on every path',
						'Open at the call:',
						'  its functions are not known: one is registered under a name that is not a literal, in ' . self::NS . 'Latte\\ShowPresenter::renderDefault()',
					),
					24,
				],
				[
					self::text(
						'dumpTrace($mail) in the Latte trace:',
						'Origin: named by the domain for `$this->createTemplate()` at line 29',
						'Events:',
						'  line 30: writes `$mail->subject`; on every path',
						'  line 31: $mail->render(__DIR__ . \'/show.latte\', [\'footer\' => \'footer\'… [renders \'show.latte\' with $footer] -> runs no body the trace reads; on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					32,
				],
			],
		);
	}

	/** An engine of a script and of a function, and a control's template its createTemplate() adds a filter to. */
	public function testAnEngineShowsItsRenders(): void
	{
		$this->analyse(
			[self::FIXTURES . '/Latte/engine.php', self::FIXTURES . '/Latte/MailControl.php'],
			[
				[
					self::text(
						'dumpTrace($latte) in the Latte trace:',
						'Origin: named by the domain for `new Engine()` at line 8',
						'Events:',
						'  line 9: $latte->addFilter(\'upper\', \'strtoupper\') [registers filter \'upper\'] -> runs no body the trace reads; on every path',
						'  line 10: $latte->render(__DIR__ . \'/show.latte\', [\'footer\' => \'footer… [renders \'show.latte\' with $footer] -> runs no body the trace reads; on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					11,
				],
				[
					self::text(
						'dumpTrace($latte) in the Latte trace:',
						'Origin: named by the domain for `new Engine()` at line 15',
						'Events:',
						'  line 16: $latte->addFunction(\'now\', \'time\') [registers function \'now\'] -> runs no body the trace reads; on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					17,
				],
				[
					self::text(
						'dumpTrace($template) in the Latte trace:',
						'Origin: named by the domain for `$this->template` at line 15',
						'Events:',
						'  line 16: $template->render(__DIR__ . \'/show.latte\') [renders \'show.latte\'] -> runs no body the trace reads; on every path',
						'Knowledge lost: nowhere',
						'Open at the call: no',
					),
					17,
				],
			],
		);
	}

	/** A value of a class reflection does not know: no domain runs its trace. */
	public function testAValueOfAnUnknownClassGetsTheNeutralTrace(): void
	{
		$this->analyse(
			[self::FIXTURES . '/Latte/unknown.php'],
			[
				[
					self::text(
						'dumpTrace($unknown):',
						'Origin: unknown origin: the trace holds no object it follows for the value here',
						'Events: none',
						'Knowledge lost: nowhere',
					),
					8,
				],
			],
		);
	}

	/** A trace entering more bodies than its budget: the calls past it are not followed, and the dump is bounded. */
	public function testATraceSpendingItsBudgetSaysSo(): void
	{
		$this->analyse(
			[self::FIXTURES . '/SpendingBuilder.php'],
			[
				[
					self::text(
						'dumpTrace($qb):',
						'Origin: created at line 13 (' . self::NS . 'QueryBuilder)',
						'Events:',
						'  line 14: $qb->select(\'a\') -> entered ' . self::NS . 'QueryBuilder::select(); on every path',
						'  line 15: handed to `$this->first($qb)` -> entered ' . self::NS . 'SpendingBuilder::first(); on every path',
						'  line 37: handed to `$this->second($qb)` -> entered ' . self::NS . 'SpendingBuilder::second(); on every path (in ' . self::NS . 'SpendingBuilder::first())',
						'  line 57: $qb->where(\'a\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 58: $qb->where(\'b\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 59: $qb->where(\'c\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 60: $qb->where(\'d\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 61: $qb->where(\'e\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 62: $qb->where(\'f\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 63: $qb->where(\'g\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 64: $qb->where(\'h\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 65: $qb->where(\'i\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 66: $qb->where(\'j\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 67: $qb->where(\'k\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 68: $qb->where(\'l\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 69: $qb->where(\'m\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 70: $qb->where(\'n\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 71: $qb->where(\'o\') -> entered ' . self::NS . 'QueryBuilder::where(); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 72: $qb->where(\'p\') -> entered ' . self::NS . 'QueryBuilder::where(); not followed (the depth or the budget of the trace is spent); on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 38: handed to `$this->second($qb)` -> entered ' . self::NS . 'SpendingBuilder::second(); on every path (in ' . self::NS . 'SpendingBuilder::first())',
						'  … 30 more',
						'Knowledge lost:',
						'  line 72: $qb->where(\'p\'): what it does is not known; on every path (in ' . self::NS . 'SpendingBuilder::second())',
						'  line 30: handed to `$this->first($qb)`: what it does is not known; on every path',
						'  line 31: $qb->orderBy(\'last\'): what it does is not known; on every path',
						'  the trace spent its budget (the trace entered 4096 bodies): no call past it was followed',
					),
					32,
				],
			],
		);
	}

	// phpcs:enable

	public function testOnlyADumpRecordsATrace(): void
	{
		$dump = $this->dump();
		$recordings = $dump->getRecordings();
		$calls = $dump->getRecorderCalls();
		$this->gatherAnalyserErrors([self::FIXTURES . '/Panel.php']);
		self::assertSame($recordings, $dump->getRecordings());
		self::assertSame($calls, $dump->getRecorderCalls());

		$this->gatherAnalyserErrors([self::FIXTURES . '/PanelBuilding.php']);
		self::assertSame($recordings + 1, $dump->getRecordings());
		self::assertGreaterThan($calls, $dump->getRecorderCalls());
	}

	/** Why the forms trace's answer is open: the containers' open reasons and the fields whose values or items it lost. */
	public function testTheFormsDomainNamesTheOpenReasonsOfContainersAndFields(): void
	{
		$domain = self::getContainer()->getService('orisai.nette.forms.traceDomain');
		self::assertInstanceOf(FormsTraceDomain::class, $domain);
		$state = new FormsTraceState(
			ComponentTreeState::empty()->withParent('form')->withOpened('form', 'a reason')->withParent('closed'),
			[
				'field' => FieldRecord::created(null, null, self::class)->withWritten(null)->withItems(
					null,
					true,
					'',
					null,
					true,
				),
				'known' => FieldRecord::created(null, null, self::class),
			],
		);

		self::assertSame(
			[
				'form' => ['a reason'],
				'field' => ['a value written to it is not known', 'its items are not known'],
			],
			$domain->openReasons($state),
		);
	}

	/** Why the component tree trace's answer is open: the open reasons of each container. */
	public function testTheComponentTreeDomainNamesTheOpenReasonsOfContainers(): void
	{
		$domain = self::getContainer()->getService('orisai.nette.component.traceDomain');
		self::assertInstanceOf(ComponentTreeTraceDomain::class, $domain);

		self::assertSame(
			['panel' => ['a reason']],
			$domain->openReasons(
				ComponentTreeState::empty()->withParent('panel')->withOpened('panel', 'a reason')->withParent('closed'),
			),
		);
	}

	/** Why the Latte trace's answer is open: the openings of each template object and the open reasons of each container. */
	public function testTheLatteDomainNamesTheOpenReasonsOfTemplatesAndContainers(): void
	{
		$domain = self::getContainer()->getService('orisai.nette.latte.traceDomain');
		self::assertInstanceOf(LatteTraceDomain::class, $domain);

		$opened = TemplateRegistry::empty()
			->withOpening(TemplateRegistry::VARIABLE, CallableFact::OPEN_PARAMETERS, 'A::b()')
			->withOpening(TemplateRegistry::FILTER, CallableFact::OPEN_LOADER, 'A::c()');
		self::assertSame(
			[
				TemplateTraceState::OWN => [
					'its variables are not known: parameters are given in an array whose keys are not known, in A::b()',
					'its filters are not known: a filter loader is registered, in A::c()',
				],
				'panel' => ['a reason'],
			],
			$domain->openReasons(
				(new TemplateTraceState(
					[
						TemplateTraceState::OWN => $opened,
						TemplateTraceState::ANYWHERE => $opened,
						TemplateTraceState::CREATED => TemplateRegistry::empty(),
					],
					TemplateRegistry::empty(),
				))->withComponentTree(
					ComponentTreeState::empty()->withParent('panel')->withOpened('panel', 'a reason')->withParent(
						'closed',
					),
				),
			),
		);
	}

	/** What a call does to a template object or an engine, of calls the trace resolved to a method. */
	public function testTheLatteLabellerNamesWhatACallDoes(): void
	{
		$labeller = new LatteTraceLabeller($this->createReflectionProvider());
		$call = static fn (string $name, Expr ...$args): MethodCall => new MethodCall(
			new Variable('template'),
			$name,
			array_map(static fn (Expr $arg): Arg => new Arg($arg), $args),
		);
		$method = static fn (string $class, string $name): ReflectionMethod => new ReflectionMethod($class, $name);
		$template = Template::class;
		$file = new Concat(new Dir(), new String_('/a.latte'));

		self::assertSame(
			"sets file 'a.latte'",
			$labeller->label($call('setFile', $file), $method($template, 'setFile')),
		);
		self::assertSame(
			'sets a file that is not a literal',
			$labeller->label($call('setFile', new Variable('file')), $method($template, 'setFile')),
		);
		self::assertSame(
			"registers filter 'upper'",
			$labeller->label($call('addFilter', new String_('upper')), $method(Engine::class, 'addFilter')),
		);
		self::assertSame(
			'registers a function under a name that is not a literal',
			$labeller->label($call('addFunction', new Variable('name')), $method($template, 'addFunction')),
		);
		self::assertSame('renders its file', $labeller->label($call('render'), $method($template, 'render')));
		self::assertSame(
			'renders a file that is not a literal with parameters that are not a literal',
			$labeller->label(
				$call('renderToString', new Variable('file'), new Variable('parameters')),
				$method($template, 'renderToString'),
			),
		);
		self::assertSame(
			"renders 'a.latte'",
			$labeller->label(
				$call('render', new String_('dir/a.latte'), new Array_([new ArrayItem(new String_('value'))])),
				$method(Engine::class, 'render'),
			),
		);
		self::assertNull($labeller->label($call('getFile'), $method($template, 'getFile')));
		self::assertNull($labeller->label($call('setFile', $file), null));
		self::assertNull($labeller->label($call('count'), $method(ArrayObject::class, 'count')));
	}

	private static function text(string ...$lines): string
	{
		return implode("\n", $lines);
	}

	private function dump(): TraceDump
	{
		$dump = self::getContainer()->getService('orisai.trace.traceDump');
		self::assertInstanceOf(TraceDump::class, $dump);

		return $dump;
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [self::FIXTURES . '/phpstan.neon'];
	}

}
