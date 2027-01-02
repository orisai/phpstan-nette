<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use Nette\Application\IPresenter;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Link\Destination\Destination;
use OriPhpstan\Nette\Link\Destination\DestinationGrammar;
use OriPhpstan\Nette\Link\Destination\DestinationProblem;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\Mapping\PresenterMapping;
use OriPhpstan\Nette\Link\Target\ActionPages;
use OriPhpstan\Nette\Link\Target\ArgumentJudge;
use OriPhpstan\Nette\Link\Target\LinkMethod;
use OriPhpstan\Nette\Link\Target\LinkTargets;
use OriPhpstan\Nette\Link\Target\ParameterReads;
use OriPhpstan\Nette\Support\Presenter\PresenterNames;
use OriPhpstan\Nette\Support\Presenter\UnknownPresenterClass;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\FinalityAnswer;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use ReflectionMethod;
use function array_key_exists;
use function array_keys;
use function array_values;
use function count;
use function implode;
use function in_array;
use function ksort;
use function preg_match;
use function sprintf;
use function strpos;
use function strrpos;
use function strtr;
use function substr;
use function ucfirst;

/**
 * Judges one reading of a link: one destination, one linking class and one container's presenter mapping.
 */
final class LinkJudge
{

	/** Argument keys Nette reads itself, or that belong to a subcomponent. */
	private const RESERVED = ['action', 'presenter', 'do', '#'];

	private DestinationGrammar $grammar;

	private LinkTargets $targets;

	private ArgumentJudge $arguments;

	private ReflectionProvider $reflectionProvider;

	private bool $reportUndefinedParameters;

	private ParameterReads $reads;

	private ?Finality $finality;

	private ?ActionPages $pages;

	public function __construct(
		DestinationGrammar $grammar,
		LinkTargets $targets,
		ArgumentJudge $arguments,
		ReflectionProvider $reflectionProvider,
		bool $reportUndefinedParameters,
		ParameterReads $reads,
		?Finality $finality = null,
		?ActionPages $pages = null
	)
	{
		$this->pages = $pages;
		$this->reads = $reads;
		$this->reportUndefinedParameters = $reportUndefinedParameters;
		$this->grammar = $grammar;
		$this->targets = $targets;
		$this->arguments = $arguments;
		$this->reflectionProvider = $reflectionProvider;
		$this->finality = $finality;
	}

	/**
	 * @param LinkContext::* $context
	 * @param ClassReflection|null $linking the presenter or component the link is made by, null for LinkGenerator and for a
	 *                                     presenter not known
	 * @param PresenterMapping|null $mapping null where the presenter mapping is not known
	 * @param bool $test whether the link is only compared with the current request (isLinkCurrent())
	 * @param Scope&DependencyTracker $scope
	 * @param bool $exact whether the linking class is the class of the object (runtimeClasses())
	 * @param string|null $unparsed the method taking the destination, where it hands it to the link generator without
	 *                              its URL parts (forward() and isLinkCurrent() on nette/application 3.2 and newer)
	 * @return list<LinkFinding>|UnjudgedReading|null null where this reading cannot be judged and the user cannot let it
	 */
	public function judge(
		string $context,
		?ClassReflection $linking,
		string $destination,
		LinkArguments $arguments,
		?PresenterMapping $mapping,
		bool $test,
		Scope $scope,
		bool $exact = false,
		?string $unparsed = null
	)
	{
		if ($unparsed !== null && preg_match('~^//|[?#]~', $destination) === 1) {
			return [new LinkFinding(
				LinkFinding::INVALID_DESTINATION,
				sprintf(
					'Link destination \'%s\' holds a \'//\', a query or a fragment, which %s() does not parse on '
						. 'nette/application 3.2 and newer: Nette reads them as a part of the presenter or the action name.',
					$destination,
					$unparsed,
				),
				'The request then names an action or a presenter that does not exist; pass the parameters as arguments.',
			)];
		}

		$parsed = $this->grammar->parse($destination, $context);
		if ($parsed instanceof DestinationProblem) {
			return [$this->problem($parsed, $linking)];
		}

		if ($parsed->hasQuery()) {
			$arguments = LinkArguments::open();
		}

		if ($parsed->getKind() === Destination::SIGNAL) {
			return $this->signal($destination, $parsed, $linking, $arguments, $test, $scope, $exact);
		}

		if ($parsed->getKind() === Destination::ALIAS) {
			if ($mapping === null) {
				return null;
			}

			$alias = (string) $parsed->getAlias();
			$scope->trackValueDependency(LinkValueExtension::class, LinkValueExtension::aliasKey($alias));
			$target = $mapping->alias($alias);
			if ($target === null) {
				return [new LinkFinding(
					LinkFinding::ALIAS_NOT_FOUND,
					sprintf(
						'Link destination \'%s\' names alias \'%s\', which the presenter factory does not define.',
						$destination,
						$alias,
					),
				)];
			}

			$parsed = $this->grammar->parse(':' . $target, LinkContext::PRESENTER);
			if (!$parsed instanceof Destination || $parsed->getKind() !== Destination::ACTION) {
				return null;
			}
		}

		return $this->action($destination, $parsed, $context, $linking, $arguments, $mapping, $test, $scope, $exact);
	}

	private function problem(DestinationProblem $problem, ?ClassReflection $linking): LinkFinding
	{
		if ($problem->getKind() === DestinationProblem::COMPONENT_LINKS_PRESENTER) {
			return new LinkFinding(
				LinkFinding::COMPONENT_LINKS_PRESENTER,
				$problem->getMessage(),
				sprintf(
					'%s links its own signals; link a presenter with $this->getPresenter()->link() or {plink}.',
					$linking === null ? 'A component' : $linking->getName(),
				),
			);
		}

		return new LinkFinding(LinkFinding::INVALID_DESTINATION, $problem->getMessage());
	}

	/**
	 * @param ClassReflection|null $linking null for a presenter not known
	 * @param Scope&DependencyTracker $scope
	 * @return list<LinkFinding>|UnjudgedReading|null
	 */
	private function signal(
		string $destination,
		Destination $parsed,
		?ClassReflection $linking,
		LinkArguments $arguments,
		bool $test,
		Scope $scope,
		bool $exact
	)
	{
		$signal = (string) $parsed->getSignal();
		$path = (string) $parsed->getComponentPath();
		if ($path !== '') {
			return UnjudgedReading::subcomponentSignal($destination, strtr($path, ':', '-'), $signal);
		}

		if ($signal === 'this') {
			return $arguments->getPositional() === []
				? []
				: [new LinkFinding(
					LinkFinding::TOO_MANY_ARGUMENTS,
					sprintf(
						'Link destination \'%s\' passes positional arguments, which \'this!\' does not take.',
						$destination,
					),
				)];
		}

		$separator = strrpos($signal, '-');
		if ($separator !== false) {
			return UnjudgedReading::subcomponentSignal(
				$destination,
				substr($signal, 0, $separator),
				substr($signal, $separator + 1),
			);
		}

		if ($linking === null) {
			return UnjudgedReading::presenter($destination, true);
		}

		$tip = $exact ? null : $this->runtimeClassTip($linking, $scope);
		if ($tip === false) {
			return UnjudgedReading::linkingClass($destination, $linking->getName(), false);
		}

		$scope->trackClassDependency($linking->getName());
		$method = $this->targets->signalMethod($linking, $signal);
		if ($method === false) {
			return null;
		}

		if ($method === null) {
			return [new LinkFinding(
				LinkFinding::SIGNAL_NOT_FOUND,
				sprintf(
					'Link destination \'%s\' names signal \'%s\', but %s has no public method handle%s().',
					$destination,
					$signal,
					$linking->getName(),
					ucfirst($signal),
				),
				$tip,
			)];
		}

		$presenter = $linking->is(Presenter::class);
		[$persistent, $parameters] = $this->targets->declaredParameters($linking);
		$fromRequest = $presenter ? [...$persistent, ...$parameters, ...self::actionParameterNames($linking)] : [];
		$read = $this->readParameters($linking, $arguments, $scope);

		return $this->arguments(
			$destination,
			$method,
			$arguments,
			$presenter && !$test ? $fromRequest : null,
			$read === null ? null : [...$persistent, ...$parameters, ...$fromRequest, ...$read],
		);
	}

	/**
	 * @param LinkContext::* $context
	 * @param Scope&DependencyTracker $scope
	 * @return list<LinkFinding>|UnjudgedReading|null
	 */
	private function action(
		string $destination,
		Destination $parsed,
		string $context,
		?ClassReflection $linking,
		LinkArguments $arguments,
		?PresenterMapping $mapping,
		bool $test,
		Scope $scope,
		bool $exact
	)
	{
		$action = $parsed->getAction();
		$presenter = $parsed->getPresenter();
		if ($action === null && $presenter === null && $linking !== null) {
			return $this->currentAction($destination, $linking, $arguments, $scope, $exact);
		}

		if ($action === null || ($action === '*' && $presenter === null)) {
			return null;
		}

		$tip = null;
		$name = null;
		if ($presenter === null) {
			if ($linking === null) {
				return UnjudgedReading::presenter($destination, false);
			}

			$tip = $exact ? null : $this->runtimeClassTip($linking, $scope);
			if ($tip === false) {
				return UnjudgedReading::linkingClass($destination, $linking->getName(), true);
			}

			$class = $linking;
		} else {
			if ($mapping === null) {
				return null;
			}

			$name = $this->presenterName($destination, $presenter, $context, $linking, $mapping, $scope, $exact);
			if ($name instanceof UnjudgedReading) {
				return $name;
			}

			$scope->trackValueDependency(LinkValueExtension::class, LinkValueExtension::classKey($name));
			try {
				$className = $mapping->classOf($name);
			} catch (UnknownPresenterClass $e) {
				return UnjudgedReading::presenterClass($destination, $name, $e->getMessage());
			}

			if ($className === null) {
				$reason = PresenterNames::isValidName($name)
					? 'the presenter factory refuses'
					: 'is not a valid presenter name';

				return [new LinkFinding(
					LinkFinding::PRESENTER_NOT_FOUND,
					sprintf(
						'Link destination \'%s\' names presenter \'%s\', which %s.',
						$destination,
						$name,
						$reason,
					),
				)];
			}

			$scope->trackClassDependency($className);
			$problem = $this->presenterClassProblem($className);
			if ($problem !== null) {
				return [new LinkFinding(
					LinkFinding::PRESENTER_NOT_FOUND,
					sprintf(
						'Link destination \'%s\' names presenter \'%s\', but class %s %s.',
						$destination,
						$name,
						$className,
						$problem,
					),
				)];
			}

			$class = $this->reflectionProvider->getClass($className);
			if ($action === '*') {
				return [];
			}
		}

		if (!$class->is(Presenter::class)) {
			return [];
		}

		$scope->trackClassDependency($class->getName());
		$action = $action === '' ? Presenter::DefaultAction : $action;
		$method = $this->targets->actionMethod($class, $action);
		if ($method === false) {
			return null;
		}

		[$persistent, $parameters] = $this->targets->declaredParameters($class);
		$fromState = $test ? null : ($context === LinkContext::GENERATOR ? [] : $persistent);
		$read = $this->readParameters($class, $arguments, $scope);
		$declared = $read === null ? null : [...$persistent, ...$parameters, ...$read];
		if ($method === null) {
			$findings = [];
			if ($this->pageMissing($class, $name, $mapping, $action, $scope)) {
				$findings[] = new LinkFinding(
					LinkFinding::ACTION_NOT_FOUND,
					sprintf(
						'Link destination \'%s\' names action \'%s\', but %s has neither action%s(), render%s() nor a template for it.',
						$destination,
						$action,
						$class->getName(),
						ucfirst($action),
						ucfirst($action),
					),
					$tip ?? 'nette/application makes the link, but the page it opens ends with an error 404.',
				);
			}

			if ($arguments->getPositional() !== []) {
				$findings[] = new LinkFinding(
					LinkFinding::TOO_MANY_ARGUMENTS,
					sprintf(
						'Link destination \'%s\' passes positional arguments, but %s has neither action%s() nor render%s() to take them.',
						$destination,
						$class->getName(),
						ucfirst($action),
						ucfirst($action),
					),
					$tip,
				);
			}

			return $arguments->isOpen()
				? $findings
				: [...$findings, ...$this->undefined(
					$destination,
					$class->getName(),
					$arguments->getNamed(),
					$declared,
				)];
		}

		return $this->arguments($destination, $method, $arguments, $fromState, $declared, $tip);
	}

	/**
	 * A link to the action being run: what none of the presenter's actions declares and no known code reads.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return list<LinkFinding>|null null where a subclass may be the presenter
	 */
	private function currentAction(
		string $destination,
		ClassReflection $presenter,
		LinkArguments $arguments,
		Scope $scope,
		bool $exact
	): ?array
	{
		if ($arguments->isOpen() || (!$exact && $this->runtimeClassTip($presenter, $scope) !== null)) {
			return null;
		}

		$scope->trackClassDependency($presenter->getName());
		[$persistent, $parameters] = $this->targets->declaredParameters($presenter);
		$read = $this->readParameters($presenter, $arguments, $scope);

		return $this->undefined(
			$destination,
			$presenter->getName(),
			$arguments->getNamed(),
			$read === null
				? null
				: [...$persistent, ...$parameters, ...self::actionParameterNames($presenter), ...$read],
		);
	}

	/**
	 * Whether the presenter renders no page for the action, which has neither its action nor its render method.
	 *
	 * @param string|null $name the presenter name the destination names, null for the linking presenter
	 * @param Scope&DependencyTracker $scope
	 */
	private function pageMissing(
		ClassReflection $class,
		?string $name,
		?PresenterMapping $mapping,
		string $action,
		Scope $scope
	): bool
	{
		if ($this->pages === null || $mapping === null) {
			return false;
		}

		if ($name === null) {
			$scope->trackValueDependency(LinkValueExtension::class, LinkValueExtension::nameKey($class->getName()));
			$name = $mapping->nameOf($class->getName());
			if ($name === null) {
				return false;
			}
		} elseif ($this->runtimeClassTip($class, $scope) === false) {
			return false;
		}

		[$readsAction, $files] = $this->reads->readsAction($class);
		foreach ($files as $file) {
			$scope->trackFileDependency($file);
		}

		return !$readsAction && $this->pages->hasPage($class, $name, $action, $scope) === false;
	}

	/**
	 * The absolute presenter name a destination names, relative ones resolved against the linking presenter's module.
	 *
	 * @param LinkContext::* $context
	 * @param Scope&DependencyTracker $scope
	 * @return string|UnjudgedReading
	 */
	private function presenterName(
		string $destination,
		string $presenter,
		string $context,
		?ClassReflection $linking,
		PresenterMapping $mapping,
		Scope $scope,
		bool $exact
	)
	{
		if ($presenter[0] === ':') {
			return substr($presenter, 1);
		}

		if ($context === LinkContext::GENERATOR) {
			return $presenter;
		}

		if ($linking === null) {
			return UnjudgedReading::presenter($destination, false);
		}

		if (!$exact && $this->runtimeClassTip($linking, $scope) === false) {
			return UnjudgedReading::linkingClass($destination, $linking->getName(), true);
		}

		$scope->trackValueDependency(LinkValueExtension::class, LinkValueExtension::nameKey($linking->getName()));
		$current = $mapping->nameOf($linking->getName());
		if ($current === null) {
			return UnjudgedReading::presenterName($destination, $linking->getName());
		}

		$separator = strrpos($current, ':');

		return $separator === false ? $presenter : substr($current, 0, $separator) . ':' . $presenter;
	}

	private function presenterClassProblem(string $className): ?string
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return 'does not exist';
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->implementsInterface(IPresenter::class)) {
			return 'is no presenter';
		}

		return $class->isAbstract() ? 'is abstract' : null;
	}

	/**
	 * The classes an object of a linking class that may have subclasses is of, in a closed project: the class where it is
	 * concrete and its concrete subclasses; each is judged as the class of the object.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return array{list<ClassReflection>, string}|string the classes, none where no object of the class exists, and the
	 *     tip stating the assumption; or why they are not known
	 */
	public function runtimeClasses(ClassReflection $class, Scope $scope)
	{
		$name = $class->getName();
		if (
			$this->finality === null
			|| $this->finality->ofClass($class, $scope->getFile(), $scope)->getReason() !== FinalityAnswer::NOT_SCANNED
		) {
			if ($this->finality === null || !$this->finality->isClosedProject()) {
				return sprintf(
					'The subclasses of %s are not all known in an open project: set projectType: closed in an application.',
					$name,
				);
			}

			$hierarchy = $this->finality->hierarchyOf($class, $scope->getFile(), $scope);
		} else {
			$hierarchy = null;
		}

		if ($hierarchy === null) {
			return sprintf(
				'%s is not part of the analysed project, so its subclasses are not known: type the object as its own class.',
				$name,
			);
		}

		if ($hierarchy->getDoubles() !== [] || $hierarchy->getUnknownDoubles() !== []) {
			return sprintf(
				'A generated or unknown test double of %s may be the object, and its links are not judged.',
				$name,
			);
		}

		$classes = $class->isAbstract() || $class->isInterface() ? [] : [$name => $class];
		foreach ($hierarchy->getConcreteSubclasses() as $subclass) {
			if (!$this->reflectionProvider->hasClass($subclass['name'])) {
				return sprintf(
					'A subclass of %s PHPStan does not reflect (an anonymous class) may be the object: declare it as a named class.',
					$name,
				);
			}

			$classes[$subclass['name']] = $this->reflectionProvider->getClass($subclass['name']);
		}

		if ($classes === []) {
			return [[], ''];
		}

		ksort($classes);

		return [
			array_values($classes),
			sprintf(
				'Closed project: an object of %s is one of %s.',
				$class->getName(),
				implode(', ', array_keys($classes)),
			),
		];
	}

	/**
	 * Whether the linking class is the class of the object at runtime, and the tip of the closed project's answer.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return string|false|null false where a subclass may be the object
	 */
	private function runtimeClassTip(ClassReflection $class, Scope $scope)
	{
		if ($class->isAbstract() || $class->isInterface()) {
			return false;
		}

		if ($this->finality === null) {
			return null;
		}

		$answer = $this->finality->ofClass($class, $scope->getFile(), $scope);
		if ($answer->isFinal()) {
			return $answer->getTip();
		}

		return $answer->getReason() === FinalityAnswer::LIBRARY ? null : false;
	}

	/**
	 * @param list<string>|null $fromState names a missing value may come from besides the link, null where a missing
	 *                                     value is not checked
	 * @param list<string>|null $declared what the target declares or reads besides the method's parameters, null
	 *                                     where it reads parameters whose names cannot be told
	 * @return list<LinkFinding>
	 */
	private function arguments(
		string $destination,
		LinkMethod $method,
		LinkArguments $arguments,
		?array $fromState,
		?array $declared,
		?string $tip = null
	): array
	{
		if ($arguments->isOpen()) {
			return [];
		}

		$positional = $arguments->getPositional();
		$named = $arguments->getNamed();
		$findings = [];
		$index = 0;
		$parameterNames = [];
		foreach ($method->getParameters() as $parameter) {
			$name = $parameter->getName();
			$parameterNames[] = $name;
			if (array_key_exists($index, $positional)) {
				$value = $positional[$index];
				$index++;
			} else {
				$value = $named[$name] ?? null;
			}

			$present = $value === null ? false : !$value->isNull()->yes();
			if (!$present) {
				if (
					$parameter->isRequired()
					&& $fromState !== null
					&& !in_array($name, $fromState, true)
				) {
					$findings[] = new LinkFinding(
						LinkFinding::MISSING_ARGUMENT,
						sprintf(
							'Link destination \'%s\' passes no value for $%s, which %s requires.',
							$destination,
							$name,
							$method->describe(),
						),
						$tip,
					);
				}

				continue;
			}

			$type = $parameter->getType();
			if ($type === null) {
				continue;
			}

			$argument = TypeCombinator::removeNull($value);
			$verdict = $this->arguments->judge($argument, $type);
			if ($verdict === ArgumentJudge::INCOMPATIBLE) {
				$findings[] = new LinkFinding(
					LinkFinding::ARGUMENT_TYPE,
					sprintf(
						'Link destination \'%s\': parameter $%s of %s expects %s, %s given, which nette/application does not convert.',
						$destination,
						$name,
						$method->describe(),
						$type,
						$argument->describe(VerbosityLevel::typeOnly()),
					),
					$tip,
				);
			} elseif ($verdict === ArgumentJudge::POSSIBLE) {
				$findings[] = new LinkFinding(
					LinkFinding::POSSIBLY_ARGUMENT_TYPE,
					sprintf(
						'Link destination \'%s\': parameter $%s of %s expects %s, %s given, which nette/application may not convert.',
						$destination,
						$name,
						$method->describe(),
						$type,
						$argument->describe(VerbosityLevel::typeOnly()),
					),
					$tip ?? 'nette/application converts a value only without loss: \'5\' to int, not \'05\' or \'1.5\'.',
				);
			}
		}

		if (array_key_exists($index, $positional)) {
			$findings[] = new LinkFinding(
				LinkFinding::TOO_MANY_ARGUMENTS,
				sprintf(
					'Link destination \'%s\' passes %s, but %s takes %d.',
					$destination,
					self::countPositional($positional) === 1 ? '1 positional argument' : self::countPositional(
						$positional,
					) . ' positional arguments',
					$method->describe(),
					count($method->getParameters()),
				),
				$tip,
			);
		}

		return [
			...$findings,
			...$this->undefined(
				$destination,
				$method->describe(),
				$named,
				$declared === null ? null : [...$parameterNames, ...$declared],
			),
		];
	}

	/**
	 * @param array<string, Type> $named
	 * @param list<string>|null $declared null where the target reads parameters whose names cannot be told
	 * @return list<LinkFinding>
	 */
	private function undefined(string $destination, string $target, array $named, ?array $declared): array
	{
		if (!$this->reportUndefinedParameters || $declared === null) {
			return [];
		}

		ksort($named);
		$findings = [];
		foreach ($named as $key => $value) {
			if (
				in_array($key, $declared, true)
				|| in_array($key, self::RESERVED, true)
				|| strpos($key, '-') !== false
			) {
				continue;
			}

			$findings[] = new LinkFinding(
				LinkFinding::POSSIBLY_UNDEFINED_PARAMETER,
				sprintf(
					'Link destination \'%s\' passes parameter \'%s\', which %s does not declare and no known code reads.',
					$destination,
					$key,
					$target,
				),
				'A read by an object the target does not pass itself to (a component\'s getPresenter(), a template\'s $presenter, '
					. 'an event handler) or by a subclass is not seen. Nette passes the parameter in the URL: declare it as a '
					. 'parameter of the method, a persistent property or a #[Parameter] property, or read it with getParameter(); '
					. 'or turn the report off with orisai.nette.link.reportUndefinedParameters: false.',
			);
		}

		return $findings;
	}

	/**
	 * @param array<int, Type> $positional
	 */
	private static function countPositional(array $positional): int
	{
		$count = 0;
		while (array_key_exists($count, $positional)) {
			$count++;
		}

		return $count;
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return list<string>|null
	 */
	private function readParameters(ClassReflection $class, LinkArguments $arguments, Scope $scope): ?array
	{
		if (!$this->reportUndefinedParameters || $arguments->isOpen() || $arguments->getNamed() === []) {
			return [];
		}

		[$names, $files] = $this->reads->of($class);
		foreach ($files as $file) {
			$scope->trackFileDependency($file);
		}

		return $names;
	}

	/**
	 * The parameter names of the presenter's action and render methods, which the request may fill for a signal.
	 *
	 * @return list<string>
	 */
	private static function actionParameterNames(ClassReflection $presenter): array
	{
		$names = [];
		foreach ($presenter->getNativeReflection()->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			$name = $method->getName();
			if (strpos($name, 'action') !== 0 && strpos($name, 'render') !== 0) {
				continue;
			}

			foreach ($method->getParameters() as $parameter) {
				$names[] = $parameter->getName();
			}
		}

		return $names;
	}

}
