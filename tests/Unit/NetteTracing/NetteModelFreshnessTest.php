<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\NetteTracing\NetteModel;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_slice;
use function file;
use function implode;
use function in_array;
use function preg_match;
use function sort;

/**
 * The classes NetteModel claims are not followed, so a method of theirs that reaches a template or runs code it is
 * handed must be one the model was reviewed against. The installed sources are read, so a vendor upgrade adding
 * such a method fails here; ModelledNetteMethodsParityTest runs the claimed ones.
 */
final class NetteModelFreshnessTest extends BaseTestCase
{

	use VersionGroupGate;

	private const REVIEWED = [
		// The renderer's own template: created, found and formatted as the Latte domain models it.
		'Nette\Application\UI\Control::setTemplateFactory',
		'Nette\Application\UI\Control::getTemplate',
		'Nette\Application\UI\Control::createTemplate',
		'Nette\Application\UI\Control::formatTemplateClass',
		'Nette\Application\UI\Control::checkTemplateClass',
		'Nette\Application\UI\Control::templatePrepareFilters',
		'Nette\Application\UI\Presenter::findTemplateFile',
		'Nette\Application\UI\Presenter::findLayoutTemplateFile',
		'Nette\Application\UI\Presenter::formatLayoutTemplateFiles',
		'Nette\Application\UI\Presenter::formatTemplateFiles',
		'Nette\Application\UI\Presenter::createTemplate',
		'Nette\Application\UI\Presenter::formatTemplateClass',
		'Nette\Application\UI\Presenter::injectPrimary',
		'Nette\Application\UI\Presenter::getTemplateFactory',
		// Writes `flashes`, which the template factory always provides.
		'Nette\Application\UI\Control::flashMessage',
		// The lifecycle itself.
		'Nette\Application\UI\Presenter::run',
		'Nette\Application\UI\Presenter::sendTemplate',
		'Nette\Application\UI\Presenter::completeTemplate',
		// Links and component reflection: static caches, persistent parameters read off the component, the modelled
		// component API (getComponent(), saveState(), getAction()) and the attribute list of #[TemplateVariable].
		'Nette\\Application\\LinkGenerator::createRequest',
		'Nette\\Application\\LinkGenerator::link',
		'Nette\\Application\\LinkGenerator::__set',
		'Nette\\Application\\UI\\ComponentReflection::getActionRenderMethod',
		'Nette\\Application\\UI\\ComponentReflection::getParameters',
		'Nette\\Application\\UI\\ComponentReflection::getPersistentComponents',
		'Nette\\Application\\UI\\ComponentReflection::getTemplateVariables',
		'Nette\\Application\\UI\\ComponentReflection::convertType',
		'Nette\\Application\\UI\\ComponentReflection::getClassesAndTraits',
		'Nette\\Application\\UI\\ComponentReflection::hasCallableMethod',
		'Nette\\Application\\UI\\ComponentReflection::saveState',
		'Nette\\Application\\UI\\ComponentReflection::__call',
		'Nette\\Application\\UI\\ComponentReflection::__set',
		'Nette\\Application\\UI\\ComponentReflection::__get',
		'Nette\\Application\\UI\\ComponentReflection::__isset',
		'Nette\\Application\\UI\\ComponentReflection::__unset',
		// The template factory: what it does is to a template it creates, which FactoryProvidedVars models.
		'Nette\Bridges\ApplicationLatte\TemplateFactory::__construct',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::createTemplate',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::injectDefaultVariables',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::setupLatte2',
		// nette/utils' SmartObject magic of the factory (nette/application 3.1).
		'Nette\Bridges\ApplicationLatte\TemplateFactory::__call',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::__get',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::__isset',
		'Nette\Bridges\ApplicationLatte\TemplateFactory::__set',
		// Attachment callbacks, component factories and persistent state: what they run is a component's own.
		'Nette\ComponentModel\Component::monitor',
		'Nette\ComponentModel\Component::notify',
		'Nette\ComponentModel\Component::refreshMonitors',
		'Nette\ComponentModel\Component::__call',
		'Nette\ComponentModel\Component::__set',
		'Nette\ComponentModel\Container::createComponent',
		// nette/utils' SmartObject magic: getters of the class's own and on* events, which SmartObjectEvents models. UI
		// Component uses the trait itself since nette/application 3.3 (component-model 4 dropped it).
		'Nette\Application\UI\Component::__call',
		'Nette\Application\UI\Component::__get',
		'Nette\Application\UI\Component::__set',
		'Nette\ComponentModel\Component::__get',
		'Nette\Application\LinkGenerator::__call',
		'Nette\Application\LinkGenerator::__get',
		'Nette\Application\UI\Link::__call',
		'Nette\Application\UI\Link::__get',
		'Nette\Application\UI\Link::__set',
		'Nette\Application\UI\MethodReflection::__call',
		'Nette\Application\UI\MethodReflection::__get',
		'Nette\Application\UI\MethodReflection::__set',
		'Nette\Application\UI\Component::validateParent',
		'Nette\Application\UI\Component::loadState',
		'Nette\Application\UI\Component::saveStatePartial',
		'Nette\Application\UI\Presenter::createRequest',
	];

	public function testEveryModelledMethodReachingATemplateOrRunningHandedCodeIsReviewed(): void
	{
		$unreviewed = [];
		foreach (NetteModel::MODELLED_CLASSES as $class) {
			$reflection = new ReflectionClass($class);
			foreach ($reflection->getMethods() as $method) {
				if ($method->getDeclaringClass()->getName() !== $class || $method->isAbstract()) {
					continue;
				}

				$file = $method->getFileName();
				self::assertIsString($file);
				$source = file($file);
				self::assertIsArray($source);
				$start = (int) $method->getStartLine();
				$body = implode('', array_slice($source, $start - 1, (int) $method->getEndLine() - $start + 1));
				$touches = preg_match('~template~i', $body) === 1
					|| preg_match('~->\$|::\$|\$[a-zA-Z_]+\(|call_user_func|Arrays::invoke~', $body) === 1;
				$name = $class . '::' . $method->getName();
				if ($touches && !in_array($name, self::REVIEWED, true)) {
					$unreviewed[] = $name;
				}
			}
		}

		sort($unreviewed);
		self::assertSame([], $unreviewed);
	}

}
