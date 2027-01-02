<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\MultiChoiceControl;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\ChoiceKeys;
use OriPhpstan\Nette\Forms\Catalog\ChoiceModel;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function count;
use function sprintf;
use function strncmp;

/**
 * Reports items whose keys the `@orisai-nette-form-choice` tag of the control's class does not take, given to
 * setItems() or to the constructor of nette/forms.
 *
 * @implements Rule<CallLike>
 */
final class ChoiceItemsRule implements Rule
{

	private bool $enabled;

	private ControlAnnotationValueTypeReader $catalog;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ControlAnnotationValueTypeReader $catalog)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->catalog = $catalog;
	}

	public function getNodeType(): string
	{
		return CallLike::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled || $node->isPartialFunctionApplication()) {
			return [];
		}

		$written = $this->itemsOf($node, $scope);
		if ($written === null) {
			return [];
		}

		[$control, $items, $useKeys] = $written;
		$classes = $control->getObjectClassNames();
		$choice = count($classes) === 1 ? $this->catalog->choiceModelForClass($classes[0]) : null;
		$type = $scope->getType($items);
		$groups = $choice === null ? null : ChoiceModel::groupsItems($classes[0]);
		$keys = $choice === null ? null : ChoiceKeys::ofItems($type, $useKeys, $groups);
		if ($choice === null || $keys === null) {
			return [];
		}

		$certain = $this->certainKey($type, $useKeys, $groups === true, $choice->getKeyDomain());
		if ($certain !== null) {
			return [$this->error($classes[0], $certain, $choice->getKeyDomain(), $node, true)];
		}

		return ChoiceKeys::isKey($choice->getKeyDomain(), $keys)->yes()
			? []
			: [$this->error($classes[0], $keys, $choice->getKeyDomain(), $node, false)];
	}

	/**
	 * A key the items certainly have and the class does not take.
	 */
	private function certainKey(Type $items, bool $useKeys, bool $groups, Type $domain): ?Type
	{
		$arrays = $items->getConstantArrays();
		if ($arrays === []) {
			$keys = ChoiceKeys::ofItems($items, $useKeys, $groups);

			return $keys !== null && $items->isIterableAtLeastOnce()->yes()
				&& (!$groups || !$items->getIterableValueType()->isArray()->yes())
				&& ChoiceKeys::isKey($domain, $keys)->no()
				? $keys
				: null;
		}

		if (count($arrays) !== 1) {
			return null;
		}

		foreach ($arrays[0]->getKeyTypes() as $i => $key) {
			$value = $arrays[0]->getValueTypes()[$i];
			if ($arrays[0]->isOptionalKey($i)) {
				continue;
			}

			if ($groups && $value->isArray()->yes()) {
				$found = $this->certainKey($value, $useKeys, $groups, $domain);
			} else {
				$itemKey = $useKeys ? $key : $value->toArrayKey();
				$found = ChoiceKeys::isKey($domain, $itemKey)->no() ? $itemKey : null;
			}

			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}

	private function error(string $class, Type $keys, Type $domain, CallLike $node, bool $certain): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			'Items of %s %s %s, its @orisai-nette-form-choice takes %s.',
			$class,
			$certain ? 'have key' : 'may have keys',
			$keys->describe(VerbosityLevel::value()),
			$domain->describe(VerbosityLevel::value()),
		))
			->identifier($certain ? 'orisai.nette.forms.choiceItemType' : 'orisai.nette.forms.possiblyChoiceItemType')
			->tip('The control reads the keys its tag declares. Change the items, or declare their keys in the tag.')
			->line($node->getStartLine())
			->build();
	}

	/**
	 * @return array{Type, Node\Expr, bool}|null the control, its items and whether their keys are the control's
	 */
	private function itemsOf(CallLike $node, Scope $scope): ?array
	{
		if ($node instanceof MethodCall && $node->name instanceof Identifier) {
			if ($node->name->toLowerString() !== 'setitems') {
				return null;
			}

			$control = $scope->getType($node->var);
			$items = self::argument($node->getArgs(), 0);
			$useKeys = self::argument($node->getArgs(), 1);
			$keys = $useKeys === null ? null : $scope->getType($useKeys);
			if ($items === null || ($keys !== null && !$keys->isTrue()->yes() && !$keys->isFalse()->yes())) {
				return null;
			}

			return self::isOfNette($control, 'setItems', $scope)
				? [$control, $items, $keys === null || $keys->isTrue()->yes()]
				: null;
		}

		if ($node instanceof New_) {
			$control = $constructed = $scope->getType($node);
		} elseif (self::isParentConstructor($node) && $scope->isInClass()) {
			$parent = $scope->getClassReflection()->getParentClass();
			if ($parent === null) {
				return null; // @codeCoverageIgnore a class without a parent has no parent constructor to call
			}

			$control = new ObjectType($scope->getClassReflection()->getName());
			$constructed = new ObjectType($parent->getName());
		} else {
			return null;
		}

		$items = self::argument($node->getArgs(), 1);

		return $items !== null && self::isOfNette(
			$constructed,
			'__construct',
			$scope,
		) ? [$control, $items, true] : null;
	}

	private static function isParentConstructor(CallLike $node): bool
	{
		return $node instanceof StaticCall
			&& $node->class instanceof Name
			&& $node->class->toLowerString() === 'parent'
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === '__construct';
	}

	/**
	 * @param array<Arg> $args
	 */
	private static function argument(array $args, int $position): ?Node\Expr
	{
		foreach ($args as $arg) {
			if ($arg->unpack || $arg->name !== null) {
				return null;
			}
		}

		return isset($args[$position]) ? $args[$position]->value : null;
	}

	/**
	 * Whether the method of a choice control is the one of nette/forms, whose arguments are known.
	 */
	private static function isOfNette(Type $control, string $method, Scope $scope): bool
	{
		if (!$control->isObject()->yes() || !$control->hasMethod($method)->yes()) {
			return false;
		}

		$declaring = $control->getMethod($method, $scope)->getDeclaringClass();

		return strncmp($declaring->getName(), 'Nette\\Forms\\Controls\\', 21) === 0
			&& ($declaring->is(ChoiceControl::class) || $declaring->is(MultiChoiceControl::class));
	}

}
