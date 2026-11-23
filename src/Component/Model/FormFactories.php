<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Model;

use Nette\Forms\Container;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\CheckboxList;
use Nette\Forms\Controls\ColorPicker;
use Nette\Forms\Controls\CsrfProtection;
use Nette\Forms\Controls\DateTimeControl;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\MultiSelectBox;
use Nette\Forms\Controls\RadioList;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use Nette\Forms\Form;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use function in_array;
use function preg_match;
use function strlen;
use function strncmp;
use function strtolower;

// What nette/forms does to the component tree, as its sources on every supported line do (FormFactoriesParityTest,
// FormFactoriesFreshnessTest): a factory of Container or Form adds a new control of a fixed class under the name it is
// given (or a fixed name) and returns it, Container::addComponent() adds the component it is given, and every other
// method nette/forms declares adds and removes no child, but those that run code they are handed or change a tree
// (FOLLOWED), whose bodies are followed.
final class FormFactories
{

	public const FACTORIES = [
		'addbutton' => Button::class,
		'addcheckbox' => Checkbox::class,
		'addcheckboxlist' => CheckboxList::class,
		'addcolor' => ColorPicker::class,
		'addcontainer' => Container::class,
		'adddate' => DateTimeControl::class,
		'adddatetime' => DateTimeControl::class,
		'addemail' => TextInput::class,
		'addfloat' => TextInput::class,
		'addhidden' => HiddenField::class,
		'addimage' => ImageButton::class,
		'addimagebutton' => ImageButton::class,
		'addinteger' => TextInput::class,
		'addmultiselect' => MultiSelectBox::class,
		'addmultiupload' => UploadControl::class,
		'addpassword' => TextInput::class,
		'addradiolist' => RadioList::class,
		'addselect' => SelectBox::class,
		'addsubmit' => SubmitButton::class,
		'addtext' => TextInput::class,
		'addtextarea' => TextArea::class,
		'addtime' => DateTimeControl::class,
		'addupload' => UploadControl::class,
	];

	// Form::addProtection() adds its control under Form::ProtectorId.
	public const PROTECTION = 'addprotection';

	public const PROTECTOR_NAME = '_token_';

	// Run code they are handed (validators, handlers, renderers), read a child lazily or remove one.

	public const FOLLOWED = [
		'Nette\\Forms\\Blueprint::generateLatte',
		'Nette\\Forms\\Blueprint::latte',
		'Nette\\Forms\\Container::getUnsafeValues',
		'Nette\\Forms\\Container::getUntrustedValues',
		'Nette\\Forms\\Container::getValues',
		'Nette\\Forms\\Container::isValid',
		'Nette\\Forms\\Container::resolveHandlerArguments',
		'Nette\\Forms\\Container::validate',
		'Nette\\Forms\\Controls\\BaseControl::addFilter',
		'Nette\\Forms\\Controls\\BaseControl::getControl',
		'Nette\\Forms\\Controls\\BaseControl::getControlPart',
		'Nette\\Forms\\Controls\\BaseControl::validate',
		'Nette\\Forms\\Controls\\Checkbox::getControl',
		'Nette\\Forms\\Controls\\Checkbox::getControlPart',
		'Nette\\Forms\\Controls\\CheckboxList::getControl',
		'Nette\\Forms\\Controls\\CheckboxList::getControlPart',
		'Nette\\Forms\\Controls\\CheckboxList::getLabelPart',
		'Nette\\Forms\\Controls\\ColorPicker::getControl',
		'Nette\\Forms\\Controls\\CsrfProtection::getControl',
		'Nette\\Forms\\Controls\\DateTimeControl::getAttributesFromRules',
		'Nette\\Forms\\Controls\\DateTimeControl::getControl',
		'Nette\\Forms\\Controls\\MultiSelectBox::getControl',
		'Nette\\Forms\\Controls\\RadioList::getControl',
		'Nette\\Forms\\Controls\\RadioList::getControlPart',
		'Nette\\Forms\\Controls\\RadioList::getLabelPart',
		'Nette\\Forms\\Controls\\SelectBox::getControl',
		'Nette\\Forms\\Controls\\SubmitButton::click',
		'Nette\\Forms\\Controls\\SubmitButton::getControl',
		'Nette\\Forms\\Controls\\SubmitButton::setValidationScope',
		'Nette\\Forms\\Controls\\TextArea::getControl',
		'Nette\\Forms\\Controls\\TextBase::getControl',
		'Nette\\Forms\\Controls\\TextInput::getControl',
		'Nette\\Forms\\Form::fireEvents',
		'Nette\\Forms\\Form::fireRenderEvents',
		'Nette\\Forms\\Form::getToggles',
		'Nette\\Forms\\Form::invokeHandlers',
		'Nette\\Forms\\Form::isSuccess',
		'Nette\\Forms\\Form::removeGroup',
		'Nette\\Forms\\Form::render',
		'Nette\\Forms\\Form::validate',
		'Nette\\Forms\\Helpers::exportRules',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::doRenderErrors',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::render',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderBody',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderControl',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderControlElement',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderControls',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderEnd',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderErrors',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderPair',
		'Nette\\Forms\\Rendering\\DefaultFormRenderer::renderPairMulti',
		'Nette\\Forms\\Rendering\\LatteRenderer::render',
		'Nette\\Forms\\Rules::addFilter',
		'Nette\\Forms\\Rules::getToggles',
		'Nette\\Forms\\Rules::getToggleStates',
		'Nette\\Forms\\Rules::validate',
		'Nette\\Forms\\Rules::validateRule',
		'Nette\\Forms\\Validator::validateValid',
	];

	// Declare `static` and return another object: a new condition branch, or the rules a branch ends in.

	public const OTHER_RETURNS = [
		'Nette\\Forms\\Rules::addCondition',
		'Nette\\Forms\\Rules::addConditionOn',
		'Nette\\Forms\\Rules::elseCondition',
		'Nette\\Forms\\Rules::endCondition',
	];

	// The methods a body of the package calls on its own object (`$this->m()`, `static::m()`, `$this[...]`), whose override
	// in a class outside it a claimed body would run.

	public const SELF_CALLED = [
		'add',
		'addcomponent',
		'addcondition',
		'addconditionon',
		'adderror',
		'addimagebutton',
		'addrule',
		'adjustoperation',
		'beforerender',
		'callevent',
		'cleanerrors',
		'createdatetime',
		'dorendererrors',
		'exportrules',
		'firerenderevents',
		'formathtmlvalue',
		'generatedataclass',
		'generatetoken',
		'getattributesfromrules',
		'getcallback',
		'getcaption',
		'getcomponent',
		'getcomponents',
		'getcomponenttree',
		'getcontrol',
		'getcontrolpart',
		'getcontrols',
		'getelementprototype',
		'geterrors',
		'getform',
		'gethtmlid',
		'gethtmlname',
		'gethttpdata',
		'gethttprequest',
		'getitem',
		'getitems',
		'getlabel',
		'getlabelpart',
		'getmethod',
		'getname',
		'getrenderedvalue',
		'getrenderer',
		'getrules',
		'getselecteditems',
		'gettogglestates',
		'gettoken',
		'gettranslator',
		'getuntrustedvalues',
		'getvalue',
		'getvalues',
		'getwrapper',
		'invokehandlers',
		'isanchored',
		'isdisabled',
		'isfilled',
		'ismethod',
		'isok',
		'isrequired',
		'issubmitted',
		'isvalid',
		'loadhttpdata',
		'lookup',
		'lookuppath',
		'monitor',
		'normalizevalue',
		'offsetexists',
		'offsetget',
		'offsetset',
		'offsetunset',
		'receivehttpdata',
		'renderbegin',
		'renderbody',
		'rendercontrol',
		'rendercontrolelement',
		'rendercontrols',
		'renderend',
		'rendererrors',
		'renderlabel',
		'renderlabelelement',
		'renderpair',
		'renderpairmulti',
		'resolvehandlerarguments',
		'sanitize',
		'setcurrentgroup',
		'sethtmlattribute',
		'sethtmltype',
		'setitems',
		'setomitted',
		'setoption',
		'setparent',
		'setsubmittedby',
		'setvalue',
		'setvalues',
		'toarray',
		'translate',
		'unmonitor',
		'validate',
		'validateequal',
		'validatelength',
		'validatemaxpostsize',
		'validaterule',
	];

	// Classes outside the package whose overrides of its methods were reviewed: they change no child.
	public const REVIEWED_OVERRIDES = ['Nette\\Application\\UI\\Form'];

	private const PACKAGE_NAMESPACE = 'Nette\\Forms\\';

	/** @var array<string, bool> */
	private static array $overriding = [];

	private function __construct()
	{
	}

	// The class a factory creates and the position of the name argument, or the fixed name; null for any other method.

	/**
	 * @return array{class-string, int|string}|null
	 */
	public static function factory(ReflectionMethod $method): ?array
	{
		$declaring = $method->getDeclaringClass()->getName();
		$name = strtolower($method->getName());
		if ($declaring === Container::class && isset(self::FACTORIES[$name])) {
			return [self::FACTORIES[$name], 0];
		}

		return $declaring === Form::class && $name === self::PROTECTION
			// @phpstan-ignore classConstant.deprecatedClass (the deprecated control is still what addProtection() adds)
			? [CsrfProtection::class, self::PROTECTOR_NAME]
			: null;
	}

	public static function addsComponent(ReflectionMethod $method): bool
	{
		return $method->getDeclaringClass()->getName() === Container::class
			&& strtolower($method->getName()) === 'addcomponent';
	}

	// Whether a class overrides, outside the package, a method a body of the package calls on itself: a claimed body would
	// run the override, so nothing is claimed on an object of the class and every body is followed.

	/**
	 * @param ReflectionClass<covariant object> $class
	 */
	public static function overridesPackage(ReflectionClass $class): bool
	{
		$name = $class->getName();
		if (isset(self::$overriding[$name])) {
			return self::$overriding[$name];
		}

		$overrides = false;
		foreach ($class->getMethods() as $method) {
			$declaring = $method->getDeclaringClass();
			if (
				self::inPackage($declaring->getName())
				|| in_array($declaring->getName(), self::REVIEWED_OVERRIDES, true)
				|| !in_array(strtolower($method->getName()), self::SELF_CALLED, true)
			) {
				continue;
			}

			$parent = $declaring->getParentClass();
			if ($parent !== false && $parent->hasMethod($method->getName())) {
				$overrides = true;

				break;
			}
		}

		return self::$overriding[$name] = $overrides;
	}

	// A claimed method declaring `static`, `self` or `$this` (natively or in its PHPDoc) returns its receiver, but those
	// returning another object.
	public static function returnsReceiver(ReflectionMethod $method): bool
	{
		if (in_array($method->getDeclaringClass()->getName() . '::' . $method->getName(), self::OTHER_RETURNS, true)) {
			return false;
		}

		$type = $method->getReturnType();
		if ($type instanceof ReflectionNamedType && in_array(strtolower($type->getName()), ['static', 'self'], true)) {
			return true;
		}

		return preg_match('~@return\\s+(static|self|\\$this)\\b~', (string) $method->getDocComment()) === 1;
	}

	// A method of nette/forms whose effect on the tree this model states: a factory, addComponent(), or one changing
	// no child.
	public static function claims(ReflectionMethod $method): bool
	{
		$declaring = $method->getDeclaringClass()->getName();
		if (
			!self::inPackage($declaring)
			|| $method->isConstructor()
			|| $method->isAbstract()
			|| strncmp($method->getName(), '__', 2) === 0
		) {
			return false;
		}

		return !in_array($declaring . '::' . $method->getName(), self::FOLLOWED, true);
	}

	private static function inPackage(string $class): bool
	{
		return strncmp($class, self::PACKAGE_NAMESPACE, strlen(self::PACKAGE_NAMESPACE)) === 0;
	}

}
