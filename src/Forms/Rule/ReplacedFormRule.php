<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Access\Action;
use OriPhpstan\Nette\Component\Access\ComponentScopes;
use OriPhpstan\Nette\Component\Access\ReplacedFactories;
use OriPhpstan\Nette\Component\Access\ReplacedFactory;
use OriPhpstan\Nette\Component\Access\ScopeUses;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Shape\ComponentSlot;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodReturnStatementsNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;

/**
 * A replaced factory whose form gives values the code of the parent class does not expect for the fields both have.
 *
 * @implements Rule<MethodReturnStatementsNode>
 */
final class ReplacedFormRule implements Rule
{

	private bool $enabled;

	private ReplacedFactories $factories;

	private ComponentScopes $scopes;

	private ScopeUses $uses;

	private FormShapes $shapes;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		ConfigurationGuard $guard,
		bool $component,
		bool $forms,
		ReplacedFactories $factories,
		ComponentScopes $scopes,
		ScopeUses $uses,
		FormShapes $shapes,
		ReflectionProvider $reflectionProvider
	)
	{
		$guard->validate();
		$this->enabled = $component && $forms;
		$this->factories = $factories;
		$this->scopes = $scopes;
		$this->uses = $uses;
		$this->shapes = $shapes;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return MethodReturnStatementsNode::class;
	}

	/**
	 * @param MethodReturnStatementsNode $node
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$factory = $this->enabled ? $this->factories->of($node) : null;
		if ($factory === null) {
			return [];
		}

		$expected = $this->shapes->exactShapeOf($factory->getDefiner()->getName(), $factory->getName())->getShape();
		$given = $expected === null
			? null
			: $this->shapes->exactShapeOf($factory->getClass()->getName(), $factory->getName())->getShape();

		if ($expected === null || $given === null) {
			return [];
		}

		$errors = $this->compare($factory, $factory->getName(), $expected, $given);
		$this->uses->emit($scope);

		return $errors;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function compare(ReplacedFactory $factory, string $path, FormShape $expected, FormShape $given): array
	{
		if ($this->isScope($expected->getClassName())) {
			return [];
		}

		$errors = [];
		foreach ($expected->getSlots() as $name => $slot) {
			$replacing = $given->getSlots()[$name] ?? null;
			$slotPath = $path . '-' . $name;
			if (
				$replacing === null
				|| $slot->getPresence() !== Certainty::HAPPENS
				|| !$this->isOfTheClass($replacing, $slot)
			) {
				continue;
			}

			$error = self::ofSlot($factory, $slotPath, $slot, $replacing);
			if ($error !== null && !$factory->allows(Action::CHANGE, $slotPath)) {
				$errors[] = $error;
			}
		}

		foreach ($expected->getContainers() as $name => $container) {
			$replacing = $given->getContainers()[$name] ?? null;
			if ($replacing !== null) {
				$errors = [...$errors, ...$this->compare($factory, $path . '-' . $name, $container, $replacing)];
			}
		}

		return $errors;
	}

	private static function ofSlot(
		ReplacedFactory $factory,
		string $path,
		ComponentSlot $expected,
		ComponentSlot $given
	): ?IdentifierRuleError
	{
		if ($expected->getOmission() === Certainty::NEVER && $given->getOmission() === Certainty::HAPPENS) {
			return $factory->changes($path, '', 'left out of the values', 'in them');
		}

		$type = $expected->getFilledValueType();
		$givenType = $given->getFilledValueType();
		if (
			$expected->isOmitted()
			|| $expected->isTypeOpaque()
			|| $given->isTypeOpaque()
			|| $givenType instanceof MixedType
			|| $type->isSuperTypeOf($givenType)->yes()
		) {
			return null;
		}

		return $factory->changes($path, 'of the value ', self::describe($givenType), self::describe($type));
	}

	/**
	 * Whether the field is of the class expected; of another one it is reported for the class.
	 */
	private function isOfTheClass(ComponentSlot $given, ComponentSlot $expected): bool
	{
		$type = $expected->getControlType();
		$givenType = $given->getControlType();

		return $type !== null && $givenType !== null && $type->isSuperTypeOf($givenType)->yes();
	}

	private function isScope(?string $class): bool
	{
		return $class !== null
			&& $this->reflectionProvider->hasClass($class)
			&& $this->scopes->isScope($this->reflectionProvider->getClass($class));
	}

	private static function describe(Type $type): string
	{
		return $type->describe(VerbosityLevel::precise());
	}

}
