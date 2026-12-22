<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeProjector;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_unique;
use function assert;
use function count;
use function in_array;
use function ltrim;
use function spl_object_id;

/**
 * Narrows the compiled `Helpers::form('x')` and `Helpers::formField('x')` to the class the paired builder attached;
 * anything less than one class all renderers agree on keeps the wide type.
 */
final class FormMacroTypeResolver implements ExpressionTypeResolverExtension
{

	private const METHOD_FORM = 'form';

	private const METHOD_FIELD = 'formField';

	private const METHOD_FIELD_PART = 'formFieldPart';

	private const METHOD_CONTAINER = 'formContainer';

	private const UNFIT = 'unfit';

	private const UNFIT_OVERRIDDEN = 'unfitOverridden';

	private FormMacroCollector $collector;

	private FormPairing $pairing;

	private MacroVerdict $verdict;

	private LatteUniverse $universe;

	private ConfigurationGuard $guard;

	private bool $enabled;

	/** @var array<string, true> */
	private array $resolving = [];

	public function __construct(
		ConfigurationGuard $guard,
		FormMacroCollector $collector,
		FormPairing $pairing,
		LatteUniverse $universe,
		MacroSuitability $suitability
	)
	{
		// Type extensions are built before the reflection provider knows the analysed paths, so validate on first use.
		$this->guard = $guard;
		$this->collector = $collector;
		$this->pairing = $pairing;
		$this->universe = $universe;
		$this->verdict = new MacroVerdict($suitability);
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || (!$expr instanceof StaticCall && !$expr instanceof ArrayDimFetch)) {
			return null;
		}

		return $this->pairing->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(Expr $expr, Scope $scope): ?Type
	{
		if ($expr instanceof StaticCall) {
			return $this->helperCallType($expr, $scope);
		}

		if ($expr instanceof ArrayDimFetch && $expr->dim !== null && self::isLatteFile($scope->getFile())) {
			$this->guard->validate();

			return $this->offsetType($expr, $scope);
		}

		return null;
	}

	public function formShapeFor(string $templateRelPath, string $formName, Scope $scope): ?Type
	{
		if ($this->pairing->hasUnresolvedRenderer($templateRelPath, $formName)) {
			return null;
		}

		$forms = $this->pairing->formsFor($templateRelPath, $formName);
		if (count($forms) !== 1) {
			return null;
		}

		$className = $forms[0]->getShape()->getClassName();
		if (ReturnShapeSupport::isClassNameUnresolved($className)) {
			return null;
		}

		return new FormShapeType(ltrim($className, '\\'), $forms[0]->shapeForTyping());
	}

	public function controlClassAt(string $templateRelPath, int $line, string $name, Scope $scope): ?string
	{
		$identities = $this->identitiesAt($templateRelPath, $line, $name);
		if ($identities === null) {
			return null;
		}

		$classes = [];
		foreach ($identities as $identity) {
			$candidates = $identity === null ? null : $identity->getClasses();
			if ($candidates === null || count($candidates) !== 1) {
				return null;
			}

			$classes[] = ltrim($candidates[0], '\\');
		}

		return count(array_unique($classes)) === 1 ? $classes[0] : null;
	}

	/**
	 * Whether LatteFormsRule certainly reports the macro at the line as unfit on every reference, so its value is typed
	 * as an error; never under a container of a dynamic name.
	 */
	public function isUnfitAt(string $templateRelPath, int $line, string $name, bool $container): bool
	{
		return $this->unfitAt($templateRelPath, $line, $name, $container) === self::UNFIT;
	}

	/**
	 * @return self::UNFIT|self::UNFIT_OVERRIDDEN|null the latter where an override of offsetGet() may give a fitting component
	 */
	private function unfitAt(string $templateRelPath, int $line, string $name, bool $container): ?string
	{
		$unfit = null;
		foreach ($this->collector->sitesFor($templateRelPath) as $site) {
			foreach ($site->getReferences() as $reference) {
				if ($reference->getLine() !== $line || $reference->getName() !== $name) {
					continue;
				}

				$formName = $site->getFormName();
				if ($formName === null || $reference->getDynamicNames() !== []) {
					return null;
				}

				$forms = $this->pairing->formsFor($templateRelPath, $formName);
				if ($forms === [] || $this->pairing->hasUnresolvedRenderer($templateRelPath, $formName)) {
					return null;
				}

				$verdict = $this->verdict->of($forms, $reference, true);
				if (
					$verdict === null
					|| $verdict[0] !== MacroVerdict::MISMATCH
					|| $verdict[1]['kind'] !== ($container
						? MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER
						: MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL)
				) {
					return null;
				}

				if ($this->verdict->overrideOf($forms, $reference, true) !== null) {
					$unfit = self::UNFIT_OVERRIDDEN;
				}

				$unfit ??= self::UNFIT;
			}
		}

		return $unfit;
	}

	/**
	 * What the name of a macro at the line is on each form the template's renderers pair it with.
	 *
	 * @return non-empty-list<ComponentIdentity|null>|null null where the line names it on several forms or container paths, a renderer is unresolved or no form pairs
	 */
	private function identitiesAt(string $templateRelPath, int $line, string $name): ?array
	{
		$formName = null;
		$containerPath = null;
		foreach ($this->collector->sitesFor($templateRelPath) as $site) {
			foreach ($site->getReferences() as $reference) {
				if ($reference->getLine() !== $line || $reference->getName() !== $name) {
					continue;
				}

				if (
					$formName !== null
					&& (
						$formName !== $site->getFormName()
						|| $containerPath !== $reference->getContainerPath()
					)
				) {
					return null;
				}

				$formName = $site->getFormName();
				$containerPath = $reference->getContainerPath();
			}
		}

		if ($formName === null) {
			return null;
		}

		if ($this->pairing->hasUnresolvedRenderer($templateRelPath, $formName)) {
			return null;
		}

		$forms = $this->pairing->formsFor($templateRelPath, $formName);
		if ($forms === []) {
			return null;
		}

		$identities = [];
		foreach ($forms as $form) {
			$identities[] = $form->identify($containerPath, $name);
		}

		return $identities;
	}

	private function helperCallType(StaticCall $call, Scope $scope): ?Type
	{
		if (
			!$call->class instanceof Name
			|| ltrim($call->class->toString(), '\\') !== Helpers::class
			|| !$call->name instanceof Identifier
			|| count($call->args) !== 1
			|| !$call->args[0] instanceof Arg
			|| !$call->args[0]->value instanceof String_
		) {
			return null;
		}

		$method = $call->name->toString();
		if (!in_array(
			$method,
			[self::METHOD_FORM, self::METHOD_FIELD, self::METHOD_FIELD_PART, self::METHOD_CONTAINER],
			true,
		)) {
			return null;
		}

		$this->guard->validate();

		$name = $call->args[0]->value->value;
		$relPath = $this->universe->relativePath($scope->getFile());

		if ($method === self::METHOD_FORM) {
			return $this->formShapeFor($relPath, $name, $scope);
		}

		$line = self::lineOf($call);
		$unfit = $this->unfitAt($relPath, $line, $name, $method === self::METHOD_CONTAINER);
		if ($unfit !== null) {
			return $unfit === self::UNFIT ? new ErrorType() : null;
		}

		$class = $this->controlClassAt($relPath, $line, $name, $scope);

		return $class === null ? null : new ObjectType($class);
	}

	private function offsetType(ArrayDimFetch $expr, Scope $scope): ?Type
	{
		assert($expr->dim !== null);
		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			$base = $scope->getType($expr->var);
			if ($base instanceof FormReplicatorType) {
				return $base->getOffsetValueType($scope->getType($expr->dim));
			}

			if (!$base instanceof FormShapeType) {
				return null;
			}

			$names = ComponentPath::offsetNames($scope->getType($expr->dim));
			if ($names === []) {
				return null;
			}

			$types = [];
			foreach ($names as $name) {
				$type = FormShapeProjector::offsetPath($base->getFormShape(), ComponentPath::split($name));
				if ($type === null) {
					return null;
				}

				$types[] = $type;
			}

			return TypeCombinator::union(...$types);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	private static function lineOf(StaticCall $call): int
	{
		$line = $call->getStartLine();

		return $line > 0 ? $line : $call->getArgs()[0]->value->getStartLine();
	}

	private static function isLatteFile(string $file): bool
	{
		return TemplatePath::is($file);
	}

}
