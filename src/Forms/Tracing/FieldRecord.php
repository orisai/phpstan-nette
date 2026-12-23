<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Rendering\DefaultFormRenderer;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use PhpParser\Node\Expr;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function in_array;
use function ksort;
use function sort;
use function spl_object_id;

/**
 * What the modelled calls on one control or container did on a path beyond its class and presence: flags as
 * certainties, values written, choice items, casting rules, the mapped type, a validation scope, event handlers.
 */
final class FieldRecord
{

	/**
	 * The most distinct values a record keeps written; one more and it is written with something the analysis does not
	 * know, as by an argument it cannot read.
	 */
	public const MAX_WRITTEN = 8;

	private const DEFAULT_RENDERER = "\0default";

	/** @var array<string, true> */
	private array $factories = [];

	/** @var Certainty::* */
	private string $required = Certainty::NEVER;

	/** @var Certainty::* */
	private string $nullable = Certainty::NEVER;

	/** @var Certainty::* */
	private string $disabled = Certainty::NEVER;

	/** @var Certainty::*|null */
	private ?string $omitted = null;

	/** @var array<string, Type> */
	private array $written = [];

	private bool $writtenUnknown = false;

	/** @var array<string, Type> */
	private array $filtered = [];

	private bool $filteredUnknown = false;

	/** @var array<string, array{Expr, bool, string, Type|null}> */
	private array $items = [];

	private bool $itemsUnknown = false;

	/** @var Certainty::* */
	private string $unchecked = Certainty::NEVER;

	/** @var array<string, bool> rule => conditional */
	private array $rules = [];

	/** @var array<string, true> */
	private array $enums = [];

	/** @var non-empty-list<string|null> the classes setMappedType() may have set, null where it ran on no path */
	private array $mappedTypes = [null];

	private ?string $declaredClass = null;

	private ?string $taggedClass = null;

	/** @var array<string, Certainty::*>|null */
	private ?array $scope = null;

	private bool $scopeUnknown = false;

	private bool $scopePartial = false;

	private ?int $scopeLine = null;

	/** @var array<string, true> */
	private array $variables = [];

	/** @var array<int, array{Expr, string}> */
	private array $clicks = [];

	/** @var array<string, array<string, true>> */
	private array $handlers = [];

	/** @var array<string, string|null> */
	private array $calls = [];

	/** @var array<string, array<string, string|null>> */
	private array $someCalls = [];

	/** @var array<string, Type>|null */
	private ?array $renderers = null;

	private bool $renderersUnknown = false;

	/**
	 * @param Type|null $itemKeys the keys of the items by their type, null where it does not tell
	 */
	public static function created(?string $factory, ?Expr $items, string $lexicalClass, ?Type $itemKeys = null): self
	{
		$record = new self();
		if ($factory !== null) {
			$record->factories[$factory] = true;
		}

		if ($items !== null) {
			$record->items[self::itemsKey($items, $itemKeys)] = [$items, true, $lexicalClass, $itemKeys];
		}

		return $record;
	}

	/**
	 * @return list<string>
	 */
	public function getFactories(): array
	{
		return array_keys($this->factories);
	}

	/**
	 * @param Certainty::* $required
	 */
	public function withRequired(string $required): self
	{
		$copy = clone $this;
		$copy->required = $required;

		return $copy;
	}

	/**
	 * @return Certainty::*
	 */
	public function getRequired(): string
	{
		return $this->required;
	}

	/**
	 * @param Certainty::* $nullable
	 */
	public function withNullable(string $nullable): self
	{
		$copy = clone $this;
		$copy->nullable = $nullable;

		return $copy;
	}

	/**
	 * @return Certainty::*
	 */
	public function getNullable(): string
	{
		return $this->nullable;
	}

	/**
	 * @param Certainty::* $disabled
	 */
	public function withDisabled(string $disabled): self
	{
		$copy = clone $this;
		$copy->disabled = $disabled;

		return $copy;
	}

	/**
	 * @return Certainty::*
	 */
	public function getDisabled(): string
	{
		return $this->disabled;
	}

	/**
	 * @param Certainty::* $omitted
	 */
	public function withOmitted(string $omitted): self
	{
		$copy = clone $this;
		$copy->omitted = $omitted;

		return $copy;
	}

	/**
	 * @return Certainty::*|null
	 */
	public function getOmitted(): ?string
	{
		return $this->omitted;
	}

	public function withWritten(?Type $type): self
	{
		if ($this->writtenUnknown) {
			return $this;
		}

		$copy = clone $this;
		if ($type === null) {
			$copy->writtenUnknown = true;
			$copy->written = [];
		} else {
			$copy->written[$type->describe(VerbosityLevel::cache())] = $type;
			$copy->boundWritten();
		}

		return $copy;
	}

	/**
	 * @return list<Type>
	 */
	public function getWritten(): array
	{
		return array_values($this->written);
	}

	/**
	 * A filter's result: the value validation may write back (null where the filter's result is not known).
	 */
	public function withFiltered(?Type $type): self
	{
		if ($this->filteredUnknown) {
			return $this;
		}

		$copy = clone $this;
		if ($type === null || count($this->filtered) >= self::MAX_WRITTEN) {
			$copy->filteredUnknown = true;
			$copy->filtered = [];
		} else {
			$copy->filtered[$type->describe(VerbosityLevel::cache())] = $type;
		}

		return $copy;
	}

	public function filteredType(): ?Type
	{
		return $this->filtered === [] ? null : TypeCombinator::union(...array_values($this->filtered));
	}

	public function isFilteredUnknown(): bool
	{
		return $this->filteredUnknown;
	}

	public function isWrittenUnknown(): bool
	{
		return $this->writtenUnknown;
	}

	/**
	 * @param Type|null $itemKeys the keys of the items by their type, null where it does not tell
	 * @param bool $exact whether the call is on this object for certain
	 */
	public function withItems(?Expr $items, bool $useKeys, string $lexicalClass, ?Type $itemKeys, bool $exact): self
	{
		$copy = clone $this;
		if ($items === null) {
			$copy->itemsUnknown = true;
		} else {
			$given = [self::itemsKey($items, $itemKeys) => [$items, $useKeys, $lexicalClass, $itemKeys]];
			$copy->items = $exact ? $given : $given + $this->items;
		}

		return $copy;
	}

	/**
	 * Items written once are typed differently where their code runs more than once.
	 */
	private static function itemsKey(Expr $items, ?Type $keys): string
	{
		return spl_object_id($items) . '|' . ($keys === null ? '' : $keys->describe(VerbosityLevel::cache()));
	}

	/**
	 * @return list<array{Expr, bool, string, Type|null}>
	 */
	public function getItems(): array
	{
		return array_values($this->items);
	}

	public function isItemsUnknown(): bool
	{
		return $this->itemsUnknown;
	}

	/**
	 * @param Certainty::* $unchecked
	 */
	public function withUnchecked(string $unchecked): self
	{
		$copy = clone $this;
		$copy->unchecked = $unchecked;

		return $copy;
	}

	/**
	 * @return Certainty::*
	 */
	public function getUnchecked(): string
	{
		return $this->unchecked;
	}

	public function withRule(string $rule, bool $conditional): self
	{
		$copy = clone $this;
		$copy->rules[$rule] = ($copy->rules[$rule] ?? true) && $conditional;

		return $copy;
	}

	/**
	 * @return array<string, bool>
	 */
	public function getRules(): array
	{
		return $this->rules;
	}

	public function withEnum(string $enum): self
	{
		$copy = clone $this;
		$copy->enums[$enum] = true;

		return $copy;
	}

	/**
	 * @return list<string>
	 */
	public function getEnums(): array
	{
		return array_keys($this->enums);
	}

	/**
	 * @param bool $exact whether the call is on this object for certain
	 */
	public function withMappedType(string $mappedType, bool $exact): self
	{
		$copy = clone $this;
		$copy->mappedTypes = $exact ? [$mappedType] : FormShape::joinMappedTypes($this->mappedTypes, [$mappedType]);

		return $copy;
	}

	/**
	 * @return non-empty-list<string|null>
	 */
	public function getMappedTypes(): array
	{
		return $this->mappedTypes;
	}

	/**
	 * @param list<string>|null $paths
	 */
	public function withScope(?array $paths): self
	{
		$copy = clone $this;
		if ($paths === null) {
			$copy->scopeUnknown = true;
			$copy->scope = null;

			return $copy;
		}

		$copy->scopeUnknown = false;
		$copy->scope = [];
		foreach ($paths as $path) {
			$copy->scope[$path] = Certainty::HAPPENS;
		}

		return $copy;
	}

	public function withoutScope(): self
	{
		$copy = clone $this;
		$copy->scope = null;
		$copy->scopeUnknown = false;
		$copy->scopeLine = null;

		return $copy;
	}

	public function hasScope(): bool
	{
		return $this->scope !== null || $this->scopeUnknown;
	}

	/**
	 * @return list<string>|null the controls of the scope set on every path; null when an argument the trace cannot
	 *     read set it on some path
	 */
	public function getCertainScope(): ?array
	{
		if ($this->scopeUnknown || $this->scope === null) {
			return null;
		}

		$ids = [];
		foreach ($this->scope as $id => $certainty) {
			if ($certainty === Certainty::HAPPENS) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	public function isScopeEverywhere(): bool
	{
		return !$this->scopePartial && !$this->scopeUnknown && $this->scope !== null && !in_array(
			Certainty::MAYBE,
			$this->scope,
			true,
		);
	}

	public function withScopeLine(int $line): self
	{
		$copy = clone $this;
		$copy->scopeLine = $line;

		return $copy;
	}

	public function getScopeLine(): ?int
	{
		return $this->scopeLine;
	}

	public function withVariable(string $name): self
	{
		if (isset($this->variables[$name])) {
			return $this;
		}

		$copy = clone $this;
		$copy->variables[$name] = true;

		return $copy;
	}

	/**
	 * @return list<string>
	 */
	public function getVariables(): array
	{
		return array_keys($this->variables);
	}

	/**
	 * A click handler stored on the button.
	 *
	 * @param string $lexicalClass the class of the body storing it
	 */
	public function withClick(Expr $handler, string $lexicalClass): self
	{
		$copy = clone $this;
		$copy->clicks[spl_object_id($handler)] = [$handler, $lexicalClass];

		return $copy;
	}

	/**
	 * @return list<array{Expr, string}>
	 */
	public function getClicks(): array
	{
		return array_values($this->clicks);
	}

	public function withHandler(string $event, string $handler): self
	{
		$copy = clone $this;
		$copy->handlers[$event][$handler] = true;

		return $copy;
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	public function getHandlers(): array
	{
		return $this->handlers;
	}

	/**
	 * The class an object of unknown origin added under the name is declared as where it is added (a parameter typed
	 * BaseControl): the floor of what the child is.
	 */
	public function withDeclaredClass(string $class): self
	{
		$copy = clone $this;
		$copy->declaredClass = $class;

		return $copy;
	}

	public function getDeclaredClass(): ?string
	{
		return $this->declaredClass;
	}

	/**
	 * The class an `@orisai-nette-form-adds` tag declares for the child: it replaces the created class and the vendor factory's.
	 */
	public function withTaggedClass(string $class): self
	{
		$copy = clone $this;
		$copy->taggedClass = $class;
		$copy->factories = [];

		return $copy;
	}

	public function getTaggedClass(): ?string
	{
		return $this->taggedClass;
	}

	/**
	 * Another method called on the control unconditionally (a modifier a catalog declares, `@orisai-nette-form-modifier`, or one
	 * reading its type by an argument).
	 *
	 * @param string|null $argument the literal string of its first argument, null for none or an unknown one
	 */
	public function withCall(string $method, ?string $argument): self
	{
		$copy = clone $this;
		$copy->calls[$method] = $argument;

		return $copy;
	}

	/**
	 * @return array<string, string|null>
	 */
	public function getCalls(): array
	{
		return $this->calls;
	}

	/**
	 * @return array<string, list<string|null>> the methods called on some paths only, or with different arguments,
	 *     each with the arguments it was called with
	 */
	public function getSomeCalls(): array
	{
		$calls = [];
		foreach ($this->someCalls as $method => $arguments) {
			$calls[$method] = array_values($arguments);
		}

		return $calls;
	}

	/**
	 * A setRenderer() of the form: the renderer replaces the earlier ones where the call is on this object for certain,
	 * else it joins them.
	 *
	 * @param Type|null $renderer the renderer set, null where the trace cannot tell its class
	 */
	public function withRenderer(?Type $renderer, bool $exact): self
	{
		if ($this->renderersUnknown) {
			return $this;
		}

		$copy = clone $this;
		if ($renderer === null) {
			$copy->renderersUnknown = true;
			$copy->renderers = null;

			return $copy;
		}

		$renderers = $exact ? [] : ($this->renderers ?? [self::DEFAULT_RENDERER => self::defaultRenderer()]);
		$renderers[$renderer->describe(VerbosityLevel::cache())] = $renderer;
		$copy->renderers = $renderers;
		$copy->boundRenderers();

		return $copy;
	}

	/**
	 * What getRenderer() returns after the calls the record holds: the default renderer where no setRenderer() ran.
	 *
	 * @return Type|null null where a renderer was set the trace cannot tell the class of
	 */
	public function rendererType(): ?Type
	{
		if ($this->renderersUnknown) {
			return null;
		}

		return $this->renderers === null
			? self::defaultRenderer()
			: TypeCombinator::union(...array_values($this->renderers));
	}

	public function joinedWith(self $other): self
	{
		if ($other === $this) {
			return $this;
		}

		$joined = new self();
		$joined->factories = $this->factories + $other->factories;
		$joined->required = self::join($this->required, $other->required);
		$joined->nullable = self::join($this->nullable, $other->nullable);
		$joined->disabled = self::join($this->disabled, $other->disabled);
		$joined->omitted = $this->omitted === null && $other->omitted === null
			? null
			: self::join($this->omitted ?? Certainty::NEVER, $other->omitted ?? Certainty::NEVER);
		$joined->writtenUnknown = $this->writtenUnknown || $other->writtenUnknown;
		$joined->written = $joined->writtenUnknown ? [] : $this->written + $other->written;
		$joined->boundWritten();
		$joined->filteredUnknown = $this->filteredUnknown || $other->filteredUnknown;
		$joined->filtered = $joined->filteredUnknown ? [] : $this->filtered + $other->filtered;
		$joined->items = $this->items + $other->items;
		$joined->itemsUnknown = $this->itemsUnknown || $other->itemsUnknown;
		$joined->unchecked = self::join($this->unchecked, $other->unchecked);
		foreach ($this->rules + $other->rules as $rule => $_) {
			$joined->rules[$rule] = !isset($this->rules[$rule], $other->rules[$rule])
				|| $this->rules[$rule]
				|| $other->rules[$rule];
		}

		$joined->enums = $this->enums + $other->enums;
		$joined->mappedTypes = FormShape::joinMappedTypes($this->mappedTypes, $other->mappedTypes);
		$joined->declaredClass = $this->declaredClass === $other->declaredClass ? $this->declaredClass : null;
		$joined->taggedClass = $this->taggedClass === $other->taggedClass ? $this->taggedClass : null;
		$joined->scopeUnknown = $this->scopeUnknown || $other->scopeUnknown;
		$joined->scopePartial = $this->scopePartial || $other->scopePartial || (($this->scope === null) !== ($other->scope === null));
		$joined->scopeLine = $this->scopeLine ?? $other->scopeLine;
		$joined->variables = $this->variables + $other->variables;
		$joined->clicks = $this->clicks + $other->clicks;
		if ($this->scope !== null || $other->scope !== null) {
			$joined->scope = [];
			foreach (($this->scope ?? []) + ($other->scope ?? []) as $path => $_) {
				$joined->scope[$path] = $this->scope === null || $other->scope === null
					? Certainty::MAYBE
					: self::join($this->scope[$path] ?? Certainty::NEVER, $other->scope[$path] ?? Certainty::NEVER);
			}
		}

		foreach ([$this->handlers, $other->handlers] as $handlers) {
			foreach ($handlers as $event => $methods) {
				$joined->handlers[$event] = ($joined->handlers[$event] ?? []) + $methods;
			}
		}

		foreach ($this->calls as $method => $argument) {
			if (array_key_exists($method, $other->calls) && $other->calls[$method] === $argument) {
				$joined->calls[$method] = $argument;
			}
		}

		$joined->renderersUnknown = $this->renderersUnknown || $other->renderersUnknown;
		if (!$joined->renderersUnknown && ($this->renderers !== null || $other->renderers !== null)) {
			$joined->renderers = ($this->renderers ?? [self::DEFAULT_RENDERER => self::defaultRenderer()])
				+ ($other->renderers ?? [self::DEFAULT_RENDERER => self::defaultRenderer()]);
			$joined->boundRenderers();
		}

		foreach ([$this, $other] as $side) {
			foreach ($side->calls as $method => $argument) {
				if (!array_key_exists($method, $joined->calls)) {
					$joined->someCalls[$method][$argument ?? "\0"] = $argument;
				}
			}

			foreach ($side->someCalls as $method => $arguments) {
				$joined->someCalls[$method] = ($joined->someCalls[$method] ?? []) + $arguments;
			}
		}

		return $joined;
	}

	/**
	 * Whether the record holds everything another one holds: joining it changes nothing.
	 */
	public function covers(self $other): bool
	{
		return $other === $this || $this->joinedWith($other)->signature() === $this->signature();
	}

	/**
	 * @return array<string, mixed>
	 */
	private function signature(): array
	{
		$keys = static function (array $values): array {
			$keys = array_map('strval', array_keys($values));
			sort($keys);

			return $keys;
		};
		$scope = $this->scope;
		if ($scope !== null) {
			ksort($scope);
		}

		$rules = $this->rules;
		ksort($rules);
		$handlers = [];
		foreach ($this->handlers as $event => $methods) {
			$handlers[$event] = $keys($methods);
		}

		ksort($handlers);
		$calls = $this->calls;
		ksort($calls);
		$someCalls = [];
		foreach ($this->someCalls as $method => $arguments) {
			$someCalls[$method] = $keys($arguments);
		}

		ksort($someCalls);

		return [
			'factories' => $keys($this->factories),
			'required' => $this->required,
			'nullable' => $this->nullable,
			'disabled' => $this->disabled,
			'omitted' => $this->omitted,
			'written' => $keys($this->written),
			'writtenUnknown' => $this->writtenUnknown,
			'filtered' => $keys($this->filtered),
			'filteredUnknown' => $this->filteredUnknown,
			'items' => $keys($this->items),
			'itemsUnknown' => $this->itemsUnknown,
			'unchecked' => $this->unchecked,
			'rules' => $rules,
			'enums' => $keys($this->enums),
			'mappedTypes' => $this->mappedTypes,
			'declaredClass' => $this->declaredClass,
			'taggedClass' => $this->taggedClass,
			'scope' => $scope,
			'scopeUnknown' => $this->scopeUnknown,
			'scopePartial' => $this->scopePartial,
			'scopeLine' => $this->scopeLine,
			'variables' => $keys($this->variables),
			'clicks' => $keys($this->clicks),
			'handlers' => $handlers,
			'calls' => $calls,
			'someCalls' => $someCalls,
			'renderers' => $this->renderers === null ? null : $keys($this->renderers),
			'renderersUnknown' => $this->renderersUnknown,
		];
	}

	public function writtenType(): ?Type
	{
		return $this->written === [] ? null : TypeCombinator::union(...array_values($this->written));
	}

	private function boundRenderers(): void
	{
		if ($this->renderers !== null && count($this->renderers) > self::MAX_WRITTEN) {
			$this->renderersUnknown = true;
			$this->renderers = null;
		}
	}

	private static function defaultRenderer(): Type
	{
		return new ObjectType(DefaultFormRenderer::class);
	}

	private function boundWritten(): void
	{
		if (count($this->written) > self::MAX_WRITTEN) {
			$this->writtenUnknown = true;
			$this->written = [];
		}
	}

	/**
	 * @param Certainty::* $left
	 * @param Certainty::* $right
	 * @return Certainty::*
	 */
	private static function join(string $left, string $right): string
	{
		if ($left === Certainty::UNKNOWN || $right === Certainty::UNKNOWN) {
			return Certainty::UNKNOWN;
		}

		return $left === $right ? $left : Certainty::MAYBE;
	}

}
