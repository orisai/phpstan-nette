<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use function assert;
use function is_int;
use function is_string;

final class RegistrationFact
{

	public const KIND_TRAIT_USE = 'traitUse';

	public const KIND_COMPONENT_MUTATION = 'componentMutation';

	public const KIND_PARAM_MUTATION = 'paramMutation';

	public const KIND_COMPONENT_FACTORY = 'componentFactory';

	/**
	 * Owners of a mutated component as syntax names them: the mutating class, one of its own components, or nothing
	 * nameable (every class is a candidate owner).
	 */
	public const OWNER_SELF = 'self';

	public const OWNER_COMPONENT = 'component';

	public const OWNER_UNKNOWN = 'unknown';

	/**
	 * The mutated component of a site that reached one without naming it, a name no Nette component can have: every
	 * component of the resolved owner is a candidate.
	 */
	public const MUTATED_ANY = '*';

	/**
	 * How the mutating statement reaches the access: as its receiver or offset-write target (direct), or through a
	 * local copy, a setParent() argument, a getter hop or a hand-over (indirect).
	 */
	public const VIA_DIRECT = 'direct';

	public const VIA_INDIRECT = 'indirect';

	/**
	 * A setItems() of a choice control held under the access: it changes the keys of the control and adds nothing.
	 */
	public const VIA_ITEMS = 'items';

	private string $kind;

	/** @var array<string, mixed> */
	private array $fields;

	/**
	 * @param array<string, mixed> $fields
	 */
	private function __construct(string $kind, array $fields)
	{
		$this->kind = $kind;
		$this->fields = $fields;
	}

	/**
	 * @param self::OWNER_* $ownerScope
	 * @param string|null $handOverCallee the callee key a hand-over site is conditional on, null for a
	 *                                    mutation spelled at the site itself
	 * @param self::VIA_* $via
	 */
	public static function componentMutation(
		string $mutatingClass,
		string $ownerScope,
		string $ownerComponent,
		string $mutatedComponent,
		?string $handOverCallee = null,
		string $mutatingMethod = '',
		string $via = self::VIA_INDIRECT
	): self
	{
		return new self(self::KIND_COMPONENT_MUTATION, [
			'mutatingClass' => $mutatingClass,
			'ownerScope' => $ownerScope,
			'ownerComponent' => $ownerComponent,
			'mutatedComponent' => $mutatedComponent,
			'handOverCallee' => $handOverCallee,
			'mutatingMethod' => $mutatingMethod,
			'via' => $via,
		]);
	}

	/**
	 * A method parameter mutated by the method itself or handed on to another callee.
	 *
	 * @param string|null $handOverCallee the callee key the parameter is handed on to, null when the method mutates it
	 */
	public static function paramMutation(
		string $paramClass,
		string $paramMethod,
		int $paramIdx,
		?string $handOverCallee = null
	): self
	{
		return new self(self::KIND_PARAM_MUTATION, [
			'paramClass' => $paramClass,
			'paramMethod' => $paramMethod,
			'paramIdx' => $paramIdx,
			'handOverCallee' => $handOverCallee,
		]);
	}

	public static function traitUse(string $className, string $traitName): self
	{
		return new self(self::KIND_TRAIT_USE, [
			'className' => $className,
			'traitName' => $traitName,
		]);
	}

	public static function componentFactory(string $className, string $component, bool $abstractClass): self
	{
		return new self(self::KIND_COMPONENT_FACTORY, [
			'className' => $className,
			'component' => $component,
			'abstractClass' => $abstractClass,
		]);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function fromArray(array $data): self
	{
		$kind = $data['kind'];
		assert(is_string($kind));
		unset($data['kind']);

		return new self($kind, $data);
	}

	/**
	 * The universe-wide key a hand-over is judged against: the callee's method name and argument position, not its
	 * class.
	 */
	public static function calleeKey(string $method, int $paramIdx): string
	{
		return $method . "\0" . $paramIdx;
	}

	public function getKind(): string
	{
		return $this->kind;
	}

	public function getMutatingClass(): string
	{
		return $this->stringField('mutatingClass');
	}

	/**
	 * @return self::OWNER_*
	 */
	public function getOwnerScope(): string
	{
		$value = $this->stringField('ownerScope');
		assert($value === self::OWNER_SELF || $value === self::OWNER_COMPONENT || $value === self::OWNER_UNKNOWN);

		return $value;
	}

	public function getOwnerComponent(): string
	{
		return $this->stringField('ownerComponent');
	}

	public function getMutatedComponent(): string
	{
		return $this->stringField('mutatedComponent');
	}

	public function getMutatingMethod(): string
	{
		return $this->stringField('mutatingMethod');
	}

	/**
	 * @return self::VIA_*
	 */
	public function getVia(): string
	{
		/** @var self::VIA_* $via */
		$via = $this->stringField('via');

		return $via;
	}

	public function isItemsMutation(): bool
	{
		return $this->getVia() === self::VIA_ITEMS;
	}

	public function isDirectMutation(): bool
	{
		return $this->stringField('via') === self::VIA_DIRECT;
	}

	public function getHandOverCallee(): ?string
	{
		$value = $this->fields['handOverCallee'] ?? null;
		assert($value === null || is_string($value));

		return $value;
	}

	public function getParamKey(): string
	{
		$idx = $this->fields['paramIdx'] ?? null;
		assert(is_int($idx));

		return self::calleeKey($this->stringField('paramMethod'), $idx);
	}

	public function getClassName(): string
	{
		return $this->stringField('className');
	}

	public function getTraitName(): string
	{
		return $this->stringField('traitName');
	}

	public function isOfAbstractClass(): bool
	{
		return $this->fields['abstractClass'] === true;
	}

	public function getComponent(): string
	{
		return $this->stringField('component');
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return ['kind' => $this->kind] + $this->fields;
	}

	private function stringField(string $key): string
	{
		$value = $this->fields[$key] ?? null;
		assert(is_string($value));

		return $value;
	}

}
