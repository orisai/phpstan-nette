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
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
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
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_key_exists;
use function in_array;
use function ltrim;
use function strtolower;

// The template class of a renderer and the control its createTemplate() is given: from its declared surface, and from
// the methods the trace ran (`RenderContextTracer::getBodies()`), whose statements and calls the per-body pass keeps
// (TemplateClassSites). A body no path runs - an overridden ancestor method nothing calls, a static method nothing
// calls - names nothing.
final class TemplateClassCandidates
{

	private const CREATE_TEMPLATE_METHOD = 'createTemplate';

	private const GET_TEMPLATE_METHOD = 'getTemplate';

	private const FACTORY_STATIC_METHOD = 'create';

	private const TEMPLATE_PROPERTY = 'template';

	private const CONVENTION_HOOK_METHODS = ['getTemplateClass', 'formatTemplateClass'];

	// The only two createTemplate() bodies that reach TemplateFactory::createTemplate() with a control without being
	// read: the vendor's own Control::createTemplate() and the Presenter override of it, both of which hand the factory
	// their `$this`.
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

	public function __construct(
		TemplateRecognizer $recognizer,
		CallResolver $calls,
		MethodSummaries $summaries,
		VendorBoundary $boundary,
		TemplateFactoryDefaultResolver $templateFactoryDefault
	)
	{
		$this->recognizer = $recognizer;
		$this->calls = $calls;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->sites = new TemplateClassSites();
	}

	// What a renderer that is no class, a script, has: the factory default or the floor.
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

		return [
			'templateClass' => $this->finalizeTemplateClass($candidates),
			'candidates' => self::finalizeTemplateClassCandidates($candidates),
			'control' => $this->finalizeCreateTemplateControl($entryClass, $controlShapes),
		];
	}

	// What one method the trace ran says of the template class and of the control createTemplate() is given, read off
	// the statements and calls the per-body pass keeps (TemplateClassSites).

	/**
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
						// The own createTemplate override IS the class's creation (spec §2
						// class-level): its trusted factory call pairs the class, never one
						// call site.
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
			return null;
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

	// Same resolvedness bar as the convention hook: only the entry class's RESOLVED
	// createTemplate() is the class's own creation - a dead body's trusted factory call falls
	// back to per-site recording and its return new records nothing.
	private function isResolvedCreateTemplateOverride(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		return $method->name->toString() === self::CREATE_TEMPLATE_METHOD
			&& $this->isResolvedMethodBody($method, $entryClass, $declaringClass);
	}

	// Only the entry class's RESOLVED hook counts: an overridden ancestor body is dead code for
	// this class and must never seed convention candidates or conflicts.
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
			return;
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
			// Delegation between the hooks (the app's formatTemplateClass() ->
			// getTemplateClass()): the resolved delegate body the trace runs carries the candidate itself.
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
		if (!$call->name instanceof Identifier || $call->name->toString() !== self::FACTORY_STATIC_METHOD) {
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
		// One candidate per (channel, className): repeat observations only append their site - the
		// first observation's certainty stands, matching finalizeTemplateClass()'s first-occurrence
		// per-channel pick.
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
			return null;
		}

		$owner = $this->recognizer->classReflectionOfType($type);

		return $owner === null ? null : ['className' => $owner->getName(), 'certainty' => Certainty::HAPPENS];
	}

	/**
	 * @return array{className: string, certainty: Certainty::*}|null
	 */
	private function resolvedSurfaceTemplateClassCandidate(ClassReflection $classReflection): ?array
	{
		$surfaces = [
			$this->recognizer->templatePropertySurface($classReflection),
			$this->recognizer->methodReturnSurface($classReflection, self::CREATE_TEMPLATE_METHOD),
			$this->recognizer->methodReturnSurface($classReflection, self::GET_TEMPLATE_METHOD),
		];

		foreach ($surfaces as $surface) {
			if ($surface === null || $this->isVendorDeclared($surface['declaringClass'])) {
				continue;
			}

			$owner = $this->informativeTemplateClassOf($surface['type']);
			if ($owner !== null) {
				return ['className' => $owner->getName(), 'certainty' => Certainty::HAPPENS];
			}
		}

		return null;
	}

	// A surface type nette/application's own classes declare is the template floor every control inherits, never a
	// user binding - nette/application documents Control::$template differently per release. One another class
	// declares, a library's base control too, is a binding.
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
		// The ladder consumes the first-encountered candidate per channel; every further candidate
		// lives only in the candidate list.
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
			// The fallback rungs are definitional, not observations, so they never enter the
			// candidate set - a floor that always exists would poison every conflict check below.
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

		// Conflicting channels (any two first-per-channel picks disagreeing on the class) keep the
		// higher-precedence channel's pick but downgrade Certainty to MAYBE - SP1 records the
		// ambiguity, SP2 judges truthiness against it. Within-channel disagreement deliberately
		// never touches the primary - the candidate list carries it.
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

	// createTemplate()'s first argument, resolved through whichever of the three shapes the call
	// really is. Null means "this call says nothing", which is NOT the OTHER verdict: a call
	// delegating to an app-level createTemplate() override is silent here precisely because the
	// trace runs the override's own body, which answers for it (`parent::createTemplate()`
	// chains resolve for free that way, however many app classes deep the chain runs).

	/**
	 * @param MethodCall|StaticCall $call
	 * @return PhpRenderFacts::CONTROL_*|null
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

		// The same receiver resolution the trust boundary itself used - never a second, looser one.
		$receiver = $call instanceof MethodCall
			? $this->recognizer->classOfReceiverExpr($call->var, $entryClass, $declaringClass)
			: $this->recognizer->staticCallReceiverClass($call, $entryClass, $declaringClass);

		if ($receiver === null) {
			return PhpRenderFacts::CONTROL_OTHER;
		}

		if ($receiver->is(UiTemplateFactory::class)) {
			// THE factory call: its own first argument is the $control, with no argument meaning
			// no control at all.
			if ($call->args === []) {
				return PhpRenderFacts::CONTROL_NONE;
			}

			$first = $this->recognizer->firstArgValue($call->args);
			if ($first instanceof Variable && $first->name === 'this') {
				return PhpRenderFacts::CONTROL_SELF;
			}

			// An explicit null is the parameter's own default spelled out - the same no-control
			// call, which `createTemplate(null, SomeTemplate::class)` is the only way to write.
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
			// The vendor body passes ITS OWN $this, so the call is only SELF when the receiver is
			// this very instance - another component's template is another component's control.
			return self::callsOnOwnInstance($call)
				? PhpRenderFacts::CONTROL_SELF
				: PhpRenderFacts::CONTROL_OTHER;
		}

		$targetFile = $target->getFileName();

		// An app-level createTemplate() override ON THIS VERY INSTANCE, whose body the trace runs as
		// the class's own. A foreign object's own createTemplate() is not read here, so however
		// app-local its file is, its argument stays unknown.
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

	// The inherited rung, and the reason an observed call site alone is not the whole answer: a
	// component that never writes createTemplate() anywhere still creates its template through the
	// vendor body it inherits, which passes $this. Recorded only where reflection proves the class
	// really reaches that body - an app-level override replaces it, and then only the override's own
	// observed calls speak. Joined with the observed shapes rather than preferred over them, so the
	// component that ALSO calls $factory->createTemplate() somewhere lands on OTHER and claims
	// nothing: "the renderer is a component, therefore it has a control" is exactly the inference
	// this corpus disproves, and the disagreement is what keeps it from being made.

	/**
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
