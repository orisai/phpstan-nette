<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use Latte\Runtime\Template as LatteRuntimeTemplate;
use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateClassSites;
use OriPhpstan\Nette\Latte\Bridge\Tracing\TemplateRecognizer;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_filter;
use function array_key_exists;
use function array_unique;
use function array_values;
use function in_array;
use function ltrim;
use function preg_replace;
use function strtolower;

/**
 * The template class of a renderer and the control its createTemplate() is given: from its declared surface and from
 * the methods the trace ran; a body no path runs names nothing.
 */
final class TemplateClassCandidates
{

	private const CREATE_TEMPLATE_METHOD = 'createTemplate';

	private const GET_TEMPLATE_METHOD = 'getTemplate';

	private const FACTORY_STATIC_METHOD = 'create';

	private const TEMPLATE_PROPERTY = 'template';

	private const CONVENTION_HOOK_METHODS = ['getTemplateClass', 'formatTemplateClass'];

	/**
	 * The vendor createTemplate() bodies that hand TemplateFactory::createTemplate() their `$this` as the control
	 * without being read.
	 */
	private const VENDOR_CONTROL_CREATE_TEMPLATE_CLASSES = [UiControl::class, UiPresenter::class];

	private const TEMPLATE_CLASS_CHANNEL_PRECEDENCE = [
		TemplateClassFact::CHANNEL_PHPDOC,
		TemplateClassFact::CHANNEL_CREATE_TEMPLATE,
		TemplateClassFact::CHANNEL_NEW,
		TemplateClassFact::CHANNEL_FACTORY_STATIC,
		TemplateClassFact::CHANNEL_GENERIC_BINDING,
	];

	private TemplateRecognizer $recognizer;

	private CallResolver $calls;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private TemplateClassSites $sites;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		TemplateRecognizer $recognizer,
		CallResolver $calls,
		MethodSummaries $summaries,
		VendorBoundary $boundary,
		TemplateFactoryDefaultResolver $templateFactoryDefault
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->recognizer = $recognizer;
		$this->calls = $calls;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->sites = new TemplateClassSites();
	}

	/**
	 * The template class of a renderer that is no class, a script: the factory default or the floor.
	 */
	public function none(): TemplateClassFact
	{
		return $this->finalizeTemplateClass([]);
	}

	/**
	 * @param list<array{ClassMethod, ClassReflection}> $bodies
	 * @return array{templateClass: TemplateClassFact, candidates: list<TemplateClassFact>, control: PhpRenderFacts::CONTROL_*|null}
	 */
	public function of(ClassReflection $entryClass, array $bodies): array
	{
		/** @var list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates */
		$candidates = [];
		/** @var list<PhpRenderFacts::CONTROL_*> $controlShapes */
		$controlShapes = [];

		$phpdoc = $this->phpdocTemplateClassCandidate($entryClass);
		if ($phpdoc !== null) {
			self::recordTemplateClassCandidate(
				$candidates,
				TemplateClassFact::CHANNEL_PHPDOC,
				$phpdoc['className'],
				$phpdoc['certainty'],
				null,
			);
		}

		$surface = $this->resolvedSurfaceTemplateClassCandidate($entryClass);
		if ($surface !== null) {
			self::recordTemplateClassCandidate(
				$candidates,
				TemplateClassFact::CHANNEL_GENERIC_BINDING,
				$surface['className'],
				$surface['certainty'],
				null,
			);
		}

		foreach ($bodies as [$node, $declaringClass]) {
			$this->observeBody($node, $entryClass, $declaringClass, $candidates, $controlShapes);
		}

		$convention = $this->conventionTemplateClass($entryClass);
		if ($convention !== null) {
			self::recordTemplateClassCandidate(
				$candidates,
				TemplateClassFact::CHANNEL_CONVENTION,
				$convention,
				Certainty::HAPPENS,
				null,
			);
		}

		return [
			'templateClass' => $this->finalizeTemplateClass($candidates),
			'candidates' => self::finalizeTemplateClassCandidates($candidates),
			'control' => $this->finalizeCreateTemplateControl($entryClass, $controlShapes),
		];
	}

	/**
	 * What one method the trace ran says of the template class and of the control createTemplate() is given.
	 *
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 * @param list<PhpRenderFacts::CONTROL_*> $controlShapes
	 */
	private function observeBody(
		ClassMethod $node,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array &$candidates,
		array &$controlShapes
	): void
	{
		$sites = $this->summaries->collected($this->sites, $node);
		$this->candidatesOfLeaves($sites['leaves'], $node, $entryClass, $declaringClass, $candidates);
		foreach ($sites['calls'] as $call) {
			$shape = $this->createTemplateControlShape($call, $entryClass, $declaringClass);
			if ($shape !== null) {
				$controlShapes[] = $shape;
			}
		}
	}

	/**
	 * @param list<array{Stmt, bool}> $leaves
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 */
	private function candidatesOfLeaves(
		array $leaves,
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array &$candidates
	): void
	{
		$isCreateTemplateOverride = $this->isResolvedCreateTemplateOverride($method, $entryClass, $declaringClass);
		$isConventionHook = $this->isResolvedConventionHook($method, $entryClass, $declaringClass);

		foreach ($leaves as [$stmt, $conditional]) {
			$certainty = $conditional ? Certainty::MAYBE : Certainty::HAPPENS;
			$site = $stmt->getStartLine();

			$methodCall = $this->methodCallExprOf($stmt) ?? $this->staticCallExprOf($stmt);
			if (
				$methodCall !== null
				&& $this->recognizer->isTrustedCreateTemplateCall($methodCall, $entryClass, $declaringClass)
			) {
				$className = $this->classConstArgClassName($methodCall->args);
				if ($className !== null) {
					self::recordTemplateClassCandidate(
						$candidates,
						// The own createTemplate() override is the class's creation: it pairs the class, not a site.
						$isCreateTemplateOverride
							? TemplateClassFact::CHANNEL_NEW
							: TemplateClassFact::CHANNEL_CREATE_TEMPLATE,
						$className,
						$certainty,
						$site,
					);
				}
			}

			if ($isConventionHook && $stmt instanceof Return_ && $stmt->expr !== null) {
				$this->recordConventionReturn($stmt, $certainty, $candidates);
			}

			$staticCall = $this->staticCallExprOf($stmt);
			if ($staticCall !== null) {
				$className = $this->factoryStaticClassName($staticCall);
				if ($className !== null) {
					self::recordTemplateClassCandidate(
						$candidates,
						TemplateClassFact::CHANNEL_FACTORY_STATIC,
						$className,
						$certainty,
						$site,
					);
				}
			}

			if (
				$isCreateTemplateOverride
				&& $stmt instanceof Return_
				&& $stmt->expr instanceof New_
				&& $stmt->expr->class instanceof Name
			) {
				$fqcn = ltrim($stmt->expr->class->toString(), '\\');
				if ($this->recognizer->hasClass($fqcn)) {
					self::recordTemplateClassCandidate(
						$candidates,
						TemplateClassFact::CHANNEL_NEW,
						$fqcn,
						$certainty,
						$site,
					);
				}
			}
		}
	}

	private function methodCallExprOf(Stmt $stmt): ?MethodCall
	{
		if ($stmt instanceof Return_) {
			return $stmt->expr instanceof MethodCall ? $stmt->expr : null;
		}

		if (!$stmt instanceof Expression) {
			return null; // @codeCoverageIgnore the sites keep returns and expression statements only
		}

		if ($stmt->expr instanceof MethodCall) {
			return $stmt->expr;
		}

		return $stmt->expr instanceof Assign && $stmt->expr->expr instanceof MethodCall ? $stmt->expr->expr : null;
	}

	private function staticCallExprOf(Stmt $stmt): ?StaticCall
	{
		if (!$stmt instanceof Expression) {
			return null;
		}

		if ($stmt->expr instanceof StaticCall) {
			return $stmt->expr;
		}

		return $stmt->expr instanceof Assign && $stmt->expr->expr instanceof StaticCall ? $stmt->expr->expr : null;
	}

	/**
	 * Whether the body is the createTemplate() the entry class resolves to, the class's own creation; an overridden
	 * one's factory call is recorded per site and its `return new` not at all.
	 */
	private function isResolvedCreateTemplateOverride(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		return $method->name->toString() === self::CREATE_TEMPLATE_METHOD
			&& $this->isResolvedMethodBody($method, $entryClass, $declaringClass);
	}

	/**
	 * Whether the body is the convention hook the entry class resolves to: an overridden one seeds nothing.
	 */
	private function isResolvedConventionHook(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		return in_array($method->name->toString(), self::CONVENTION_HOOK_METHODS, true)
			&& $this->isResolvedMethodBody($method, $entryClass, $declaringClass);
	}

	private function isResolvedMethodBody(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		$resolved = $this->calls->nativeMethodOn($entryClass, $method->name->toString());

		return $resolved !== null
			&& $resolved->getDeclaringClass()->getName() === $declaringClass->getName()
			&& $resolved->getStartLine() === $method->getStartLine();
	}

	/**
	 * @param Certainty::* $certainty
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 */
	private function recordConventionReturn(Return_ $stmt, string $certainty, array &$candidates): void
	{
		$expr = $stmt->expr;
		if ($expr === null) {
			return; // @codeCoverageIgnore the caller passes a return of a value only
		}

		if (
			$expr instanceof ClassConstFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'class'
			&& $expr->class instanceof Name
		) {
			$fqcn = ltrim($expr->class->toString(), '\\');
			if ($this->recognizer->hasClass($fqcn)) {
				self::recordTemplateClassCandidate(
					$candidates,
					TemplateClassFact::CHANNEL_CONVENTION,
					$fqcn,
					$certainty,
					$stmt->getStartLine(),
				);

				return;
			}
		}

		if (
			$expr instanceof MethodCall
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& in_array($expr->name->toString(), self::CONVENTION_HOOK_METHODS, true)
		) {
			// One hook delegating to the other: the delegate's body the trace runs carries the candidate.
			return;
		}

		self::recordTemplateClassCandidate(
			$candidates,
			TemplateClassFact::CHANNEL_CONVENTION,
			TemplateClassFact::DYNAMIC_CLASS_NAME,
			$certainty,
			$stmt->getStartLine(),
		);
	}

	/**
	 * @param array<Node> $args
	 */
	private function classConstArgClassName(array $args): ?string
	{
		foreach ($args as $arg) {
			if (!$arg instanceof Arg || !$arg->value instanceof ClassConstFetch) {
				continue;
			}

			$fetch = $arg->value;
			if (
				!$fetch->name instanceof Identifier
				|| $fetch->name->toString() !== 'class'
				|| !$fetch->class instanceof Name
			) {
				continue;
			}

			$fqcn = ltrim($fetch->class->toString(), '\\');
			if ($this->recognizer->hasClass($fqcn)) {
				return $fqcn;
			}
		}

		return null;
	}

	private function factoryStaticClassName(StaticCall $call): ?string
	{
		if (
			!$call->name instanceof Identifier
			|| $call->name->toString() !== self::FACTORY_STATIC_METHOD
			|| $call->isPartialFunctionApplication()
		) {
			return null;
		}

		if (!$call->class instanceof Name) {
			return null;
		}

		$className = $call->class->toString();
		if (in_array(strtolower($className), ['self', 'parent', 'static'], true)) {
			return null;
		}

		$fqcn = ltrim($className, '\\');

		return $this->recognizer->hasClass($fqcn) && $this->recognizer->isTemplateIshType(new ObjectType($fqcn))
			? $fqcn
			: null;
	}

	/**
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 * @param TemplateClassFact::CHANNEL_* $channel
	 * @param Certainty::* $certainty
	 */
	private static function recordTemplateClassCandidate(
		array &$candidates,
		string $channel,
		string $className,
		string $certainty,
		?int $site
	): void
	{
		// One candidate per channel and class: a repeat only appends its site, the first certainty stands.
		foreach ($candidates as $index => $candidate) {
			if ($candidate['channel'] === $channel && $candidate['className'] === $className) {
				if ($site !== null) {
					$candidates[$index]['sites'][] = $site;
				}

				return;
			}
		}

		$candidates[] = [
			'channel' => $channel,
			'className' => $className,
			'certainty' => $certainty,
			'sites' => $site === null ? [] : [$site],
		];
	}

	/**
	 * @return array{className: string, certainty: Certainty::*}|null
	 */
	private function phpdocTemplateClassCandidate(ClassReflection $classReflection): ?array
	{
		$resolvedPhpDoc = $classReflection->getResolvedPhpDoc();
		if ($resolvedPhpDoc === null) {
			return null;
		}

		$propertyTag = $resolvedPhpDoc->getPropertyTags()[self::TEMPLATE_PROPERTY] ?? null;
		if ($propertyTag === null) {
			return null;
		}

		$type = $propertyTag->getReadableType() ?? $propertyTag->getWritableType();
		if ($type === null) {
			return null; // @codeCoverageIgnore a property tag has a readable or a writable type
		}

		$owner = $this->recognizer->classReflectionOfType($type);

		return $owner === null ? null : ['className' => $owner->getName(), 'certainty' => Certainty::HAPPENS];
	}

	/**
	 * @return array{className: string, certainty: Certainty::*}|null
	 */
	private function resolvedSurfaceTemplateClassCandidate(ClassReflection $classReflection): ?array
	{
		foreach ($this->surfaces($classReflection) as $surface) {
			if ($this->isVendorDeclared($surface['declaringClass'])) {
				continue;
			}

			$owner = $this->informativeTemplateClassOf($surface['type']);
			if ($owner !== null) {
				return ['className' => $owner->getName(), 'certainty' => Certainty::HAPPENS];
			}
		}

		return null;
	}

	/**
	 * @return list<array{type: Type, declared: Type, declaringClass: ClassReflection}>
	 */
	private function surfaces(ClassReflection $classReflection): array
	{
		return array_values(array_filter([
			$this->recognizer->templatePropertySurface($classReflection),
			$this->recognizer->methodReturnSurface($classReflection, self::CREATE_TEMPLATE_METHOD),
			$this->recognizer->methodReturnSurface($classReflection, self::GET_TEMPLATE_METHOD),
		]));
	}

	/**
	 * The first-party files telling whether the classes the renderer's surface names are templates.
	 *
	 * @return list<string>
	 */
	public function judgedFiles(ClassReflection $classReflection): array
	{
		$classNames = [];
		foreach ($this->surfaces($classReflection) as $surface) {
			$classNames = [
				...$classNames,
				...$surface['type']->getObjectClassNames(),
				...$surface['declared']->getObjectClassNames(),
			];
		}

		$files = [];
		foreach (array_unique($classNames) as $className) {
			if (!$this->reflectionProvider->hasClass($className)) {
				continue;
			}

			$class = $this->reflectionProvider->getClass($className);
			foreach ([$class, ...$class->getParents(), ...array_values($class->getInterfaces())] as $declaring) {
				$file = $declaring->getFileName();
				if ($file !== null && $this->boundary->isFirstParty($file)) {
					$files[] = $file;
				}
			}
		}

		return array_values(array_unique($files));
	}

	/**
	 * Whether nette/application's own classes declare the surface: the template floor every control inherits, never a
	 * binding; one any other class declares, a library's base control too, is a binding.
	 */
	private function isVendorDeclared(ClassReflection $declaringClass): bool
	{
		return $declaringClass->getFileName() === null
			|| in_array($declaringClass->getName(), NetteModel::MODELLED_CLASSES, true);
	}

	private function informativeTemplateClassOf(Type $type): ?ClassReflection
	{
		$owner = $this->recognizer->classReflectionOfType($type);
		if ($owner === null || $owner->getName() === UiTemplate::class) {
			return null;
		}

		if (!$owner->is(UiTemplate::class) && !$owner->is(LatteRuntimeTemplate::class)) {
			return null;
		}

		return $owner;
	}

	/**
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 */
	private function finalizeTemplateClass(array $candidates): TemplateClassFact
	{
		// The first candidate per channel; any further one lives only in the candidate list.
		$firstPerChannel = [];
		foreach ($candidates as $candidate) {
			if (!array_key_exists($candidate['channel'], $firstPerChannel)) {
				$firstPerChannel[$candidate['channel']] = $candidate;
			}
		}

		$winner = null;
		foreach (self::TEMPLATE_CLASS_CHANNEL_PRECEDENCE as $channel) {
			if (array_key_exists($channel, $firstPerChannel)) {
				$winner = $firstPerChannel[$channel];

				break;
			}
		}

		if ($winner === null) {
			// The fallbacks are no candidates: a floor that always exists would conflict with every observation.
			$factoryDefault = $this->templateFactoryDefault->resolve();
			if ($factoryDefault !== null) {
				return new TemplateClassFact(
					$factoryDefault,
					TemplateClassFact::CHANNEL_FACTORY_DEFAULT,
					Certainty::HAPPENS,
				);
			}

			return new TemplateClassFact(
				UiTemplate::class,
				TemplateClassFact::CHANNEL_TEMPLATE_FLOOR,
				Certainty::HAPPENS,
			);
		}

		// Channels disagreeing keep the first channel's class as maybe, for the pairing judge; a disagreement within a
		// channel stays in the candidate list only.
		foreach ($firstPerChannel as $channel => $candidate) {
			if ($channel !== $winner['channel'] && $candidate['className'] !== $winner['className']) {
				return new TemplateClassFact($winner['className'], $winner['channel'], Certainty::MAYBE);
			}
		}

		return new TemplateClassFact($winner['className'], $winner['channel'], $winner['certainty']);
	}

	/**
	 * @param list<array{channel: TemplateClassFact::CHANNEL_*, className: string, certainty: Certainty::*, sites: list<int>}> $candidates
	 * @return list<TemplateClassFact>
	 */
	private static function finalizeTemplateClassCandidates(array $candidates): array
	{
		$facts = [];
		foreach ($candidates as $candidate) {
			$facts[] = new TemplateClassFact(
				$candidate['className'],
				$candidate['channel'],
				$candidate['certainty'],
				$candidate['sites'],
			);
		}

		return $facts;
	}

	/**
	 * The control a createTemplate() call gives the template factory.
	 *
	 * @param MethodCall|StaticCall $call
	 * @return PhpRenderFacts::CONTROL_*|null null where the call says nothing: a call of a first-party override on the
	 *   own instance, whose body the trace runs and which answers for it
	 */
	private function createTemplateControlShape(
		$call,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): ?string
	{
		if (!$this->recognizer->isTrustedCreateTemplateCall($call, $entryClass, $declaringClass)) {
			return null;
		}

		// The receiver resolution the trust check used, never a looser one.
		$receiver = $call instanceof MethodCall
			? $this->recognizer->classOfReceiverExpr($call->var, $entryClass, $declaringClass)
			: $this->recognizer->staticCallReceiverClass($call, $entryClass, $declaringClass);

		if ($receiver === null) {
			return PhpRenderFacts::CONTROL_OTHER; // @codeCoverageIgnore the trust check above fails without this receiver
		}

		if ($receiver->is(UiTemplateFactory::class)) {
			if ($call->args === []) {
				return PhpRenderFacts::CONTROL_NONE;
			}

			$first = $this->recognizer->firstArgValue($call->args);
			if ($first instanceof Variable && $first->name === 'this') {
				return PhpRenderFacts::CONTROL_SELF;
			}

			// An explicit null, as in `createTemplate(null, SomeTemplate::class)`, passes no control either.
			$literal = $first === null ? null : $this->recognizer->literalType($first);

			return $literal !== null && $literal->isNull()->yes()
				? PhpRenderFacts::CONTROL_NONE
				: PhpRenderFacts::CONTROL_OTHER;
		}

		$target = $this->calls->nativeMethodOn($receiver, self::CREATE_TEMPLATE_METHOD);
		if ($target === null) {
			return PhpRenderFacts::CONTROL_OTHER;
		}

		if (self::isVendorControlCreateTemplate($target->getDeclaringClass()->getName())) {
			// The vendor body passes its own `$this`: another component's template has that component as control.
			return self::callsOnOwnInstance($call)
				? PhpRenderFacts::CONTROL_SELF
				: PhpRenderFacts::CONTROL_OTHER;
		}

		$targetFile = $target->getFileName();

		// A first-party override on the own instance answers for itself; another object's one is not read here.
		return self::callsOnOwnInstance($call) && $targetFile !== false && $this->boundary->isFirstParty($targetFile)
			? null
			: PhpRenderFacts::CONTROL_OTHER;
	}

	/**
	 * @param MethodCall|StaticCall $call
	 */
	private static function callsOnOwnInstance($call): bool
	{
		if ($call instanceof MethodCall) {
			return $call->var instanceof Variable && $call->var->name === 'this';
		}

		return $call->class instanceof Name
			&& in_array(strtolower($call->class->toString()), ['self', 'parent', 'static'], true);
	}

	/**
	 * The observed control shapes joined, with SELF for a class reaching the vendor createTemplate() it inherits;
	 * shapes disagreeing join to OTHER.
	 *
	 * @param list<PhpRenderFacts::CONTROL_*> $observed
	 * @return PhpRenderFacts::CONTROL_*|null
	 */
	private function finalizeCreateTemplateControl(ClassReflection $entryClass, array $observed): ?string
	{
		$shapes = $observed;
		if ($this->inheritsVendorCreateTemplate($entryClass)) {
			$shapes[] = PhpRenderFacts::CONTROL_SELF;
		}

		$joined = null;
		foreach ($shapes as $shape) {
			if ($joined === null) {
				$joined = $shape;

				continue;
			}

			if ($joined !== $shape) {
				return PhpRenderFacts::CONTROL_OTHER;
			}
		}

		return $joined;
	}

	/**
	 * The class Nette's own Control::formatTemplateClass() gives a control's template, `<Name>Template` where it is a
	 * template class; null for a presenter and for a control overriding a method that chooses the class.
	 */
	private function conventionTemplateClass(ClassReflection $entryClass): ?string
	{
		if (!$entryClass->is(UiControl::class) || $entryClass->is(UiPresenter::class)) {
			return null;
		}

		foreach ([...self::CONVENTION_HOOK_METHODS, 'checkTemplateClass', self::CREATE_TEMPLATE_METHOD] as $method) {
			$resolved = $this->calls->nativeMethodOn($entryClass, $method);
			if ($resolved !== null && $resolved->getDeclaringClass()->getName() !== UiControl::class) {
				return null;
			}
		}

		$className = (string) preg_replace('#Control$#', '', $entryClass->getName()) . 'Template';

		return $this->recognizer->hasClass($className)
			&& $this->reflectionProvider->getClass($className)->is(UiTemplate::class)
			? $className
			: null;
	}

	private function inheritsVendorCreateTemplate(ClassReflection $entryClass): bool
	{
		if (!$entryClass->is(UiControl::class)) {
			return false;
		}

		$method = $this->calls->nativeMethodOn($entryClass, self::CREATE_TEMPLATE_METHOD);

		return $method !== null && self::isVendorControlCreateTemplate($method->getDeclaringClass()->getName());
	}

	private static function isVendorControlCreateTemplate(string $declaringClassName): bool
	{
		return in_array($declaringClassName, self::VENDOR_CONTROL_CREATE_TEMPLATE_CLASSES, true);
	}

}
