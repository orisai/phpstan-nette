<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Rule;

use Nette\Application\LinkGenerator;
use Nette\Application\UI\Component;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\LinkArguments;
use OriPhpstan\Nette\Link\LinkFinding;
use OriPhpstan\Nette\Link\LinkJudge;
use OriPhpstan\Nette\Link\Mapping\PresenterMappings;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function array_slice;
use function count;
use function in_array;
use function is_int;
use function preg_match;
use function sprintf;
use function strpos;
use function ucfirst;

/**
 * Judges the links PHP code makes through a presenter, a component or LinkGenerator.
 *
 * @implements MultipleNodeTypesRule<MethodCall|NullsafeMethodCall>
 */
final class LinkCallRule implements MultipleNodeTypesRule
{

	private const PREFIX = 'orisai.nette.link.';

	/** The methods taking a destination, with whether they only compare it with the current request. */
	private const METHODS = [
		'link' => false,
		'lazylink' => false,
		'redirect' => false,
		'redirectpermanent' => false,
		'forward' => false,
		'islinkcurrent' => true,
		'canonicalize' => true,
	];

	/** The parameter names of the destination and the arguments, across the methods and nette/application lines. */
	private const NAMED_POSITIONS = ['destination' => 0, 'dest' => 0, 'args' => 1, 'params' => 1];

	/** The methods passing the destination to the link generator unparsed (nette/application 3.2 and newer). */
	private const UNPARSED = ['forward', 'islinkcurrent'];

	private LinkJudge $judge;

	private PresenterMappings $mappings;

	private bool $enabled;

	private bool $unparsedDestinations;

	/**
	 * @param bool $unparsedDestinations whether forward() and isLinkCurrent() skip the destination's URL parts
	 */
	public function __construct(
		ConfigurationGuard $guard,
		LinkJudge $judge,
		PresenterMappings $mappings,
		bool $unparsedDestinations
	)
	{
		$guard->validate();
		$this->judge = $judge;
		$this->mappings = $mappings;
		$this->enabled = $guard->isLinkEnabled();
		$this->unparsedDestinations = $unparsedDestinations;
	}

	public function getNodeType(): string
	{
		return MethodCall::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [MethodCall::class, NullsafeMethodCall::class];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $node
	 * @param Scope&DependencyTracker $scope
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled || !$node->name instanceof Identifier) {
			return [];
		}

		$method = $node->name->toLowerString();
		if (!isset(self::METHODS[$method])) {
			return [];
		}

		$receiver = $scope->getType($node->var);
		if ((new ObjectType(LinkGenerator::class))->isSuperTypeOf($receiver)->yes()) {
			if ($method !== 'link') {
				return [];
			}

			$context = LinkContext::GENERATOR;
			$linking = [null];
		} elseif ((new ObjectType(Component::class))->isSuperTypeOf($receiver)->yes()) {
			$presenter = (new ObjectType(Presenter::class))->isSuperTypeOf($receiver);
			if ($presenter->maybe()) {
				return [];
			}

			$context = $presenter->yes() ? LinkContext::PRESENTER : LinkContext::COMPONENT;
			$linking = $receiver->getObjectClassReflections();
			if ($linking === []) {
				return []; // @codeCoverageIgnore a component type names its classes
			}
		} else {
			return [];
		}

		$arguments = self::callArguments($node->getArgs());
		if ($arguments === null || $arguments === []) {
			return [];
		}

		$destinationType = $scope->getType($arguments[0]->value);
		if ($destinationType->isNull()->yes() || $destinationType->isString()->no()) {
			return [];
		}

		$destinations = [];
		foreach ($destinationType->getConstantStrings() as $constant) {
			$destinations[] = $constant->getValue();
		}

		if ($destinations === []) {
			return $destinationType->isString()->yes() ? [self::dynamic($node, $method)] : [];
		}

		foreach ($destinations as $destination) {
			if (
				$this->unparsedDestinations
				&& in_array($method, self::UNPARSED, true)
				&& preg_match('~^//|[?#]~', $destination) === 1
			) {
				return [];
			}
		}

		$linkArguments = $context === LinkContext::GENERATOR
			? self::generatorArguments($arguments, $scope)
			: self::componentArguments($arguments, $scope);

		return $this->judgeAll(
			$node,
			$context,
			$linking,
			$destinations,
			$linkArguments,
			self::METHODS[$method],
			$scope,
		);
	}

	/**
	 * @param LinkContext::* $context
	 * @param list<ClassReflection|null> $linking
	 * @param list<string> $destinations
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	private function judgeAll(
		Node $node,
		string $context,
		array $linking,
		array $destinations,
		LinkArguments $arguments,
		bool $test,
		Scope $scope
	): array
	{
		$mappings = $this->mappings->get() ?? [null];
		$readings = 0;
		$kindCounts = [];
		$findings = [];
		foreach ($destinations as $destination) {
			foreach ($linking as $class) {
				foreach ($mappings as $mapping) {
					$readings++;
					$judged = $this->judge->judge($context, $class, $destination, $arguments, $mapping, $test, $scope);
					$kinds = [];
					foreach ($judged ?? [] as $finding) {
						$findings[$finding->key()] ??= $finding;
						$kinds[$finding->getKind()] = true;
					}

					foreach ($kinds as $kind => $true) {
						$kindCounts[$kind] = ($kindCounts[$kind] ?? 0) + 1;
					}
				}
			}
		}

		$errors = [];
		foreach ($findings as $finding) {
			$errors[] = self::error($node, $finding, ($kindCounts[$finding->getKind()] ?? 0) >= $readings);
		}

		return $errors;
	}

	private static function error(Node $node, LinkFinding $finding, bool $certain): IdentifierRuleError
	{
		$builder = RuleErrorBuilder::message($finding->getMessage())
			->identifier(self::PREFIX . self::identifier($finding->getKind(), $certain))
			->line($node->getStartLine());
		$tip = $finding->getTip();
		if (!$certain) {
			$builder->tip('Not every destination, linking class or container the link may have reads it so.');
		}

		if ($tip !== null) {
			$builder->tip($tip);
		}

		return $builder->build();
	}

	private static function identifier(string $kind, bool $certain): string
	{
		return $certain || strpos($kind, 'possibly') === 0 ? $kind : 'possibly' . ucfirst($kind);
	}

	private static function dynamic(Node $node, string $method): IdentifierRuleError
	{
		return RuleErrorBuilder::message(
			sprintf('The destination of %s() is not a constant string, so the link is not checked.', $method),
		)
			->identifier(self::PREFIX . LinkFinding::DYNAMIC_DESTINATION)
			->line($node->getStartLine())
			->tip('A destination passed in or read from a structure is not followed yet.')
			->build();
	}

	/**
	 * The arguments in the order the method declares them: the destination first.
	 *
	 * @param array<Arg> $arguments
	 * @return list<Arg>|null null where they cannot be put in order
	 */
	private static function callArguments(array $arguments): ?array
	{
		$ordered = [];
		$named = [];
		foreach ($arguments as $argument) {
			if ($argument->name === null) {
				$ordered[] = $argument;

				continue;
			}

			$position = self::NAMED_POSITIONS[$argument->name->toLowerString()] ?? null;
			if ($position === null) {
				return null;
			}

			$named[$position] = $argument;
		}

		if (isset($named[0])) {
			if ($ordered !== []) {
				return null;
			}

			$ordered[] = $named[0];
		}

		if (isset($named[1])) {
			if (count($ordered) !== 1) {
				return null;
			}

			$ordered[] = $named[1];
		}

		return $ordered !== [] && $ordered[0]->unpack ? null : $ordered;
	}

	/**
	 * Component::link() and its relatives take one array of arguments, or every argument after the destination.
	 *
	 * @param list<Arg> $arguments
	 */
	private static function componentArguments(array $arguments, Scope $scope): LinkArguments
	{
		$rest = array_slice($arguments, 1);
		foreach ($rest as $argument) {
			if ($argument->unpack) {
				return LinkArguments::open();
			}
		}

		if (count($rest) === 1) {
			$type = $scope->getType($rest[0]->value);
			$array = $type->isArray();
			if ($array->yes()) {
				return self::fromArray($type);
			}

			if ($array->maybe()) {
				return LinkArguments::open();
			}
		}

		$positional = [];
		foreach ($rest as $argument) {
			$positional[] = $scope->getType($argument->value);
		}

		return LinkArguments::known($positional, []);
	}

	/**
	 * @param list<Arg> $arguments
	 */
	private static function generatorArguments(array $arguments, Scope $scope): LinkArguments
	{
		if (count($arguments) > 2) {
			return LinkArguments::open();
		}

		if (!isset($arguments[1])) {
			return LinkArguments::known([], []);
		}

		if ($arguments[1]->unpack) {
			return LinkArguments::open();
		}

		$type = $scope->getType($arguments[1]->value);

		return $type->isArray()->yes() ? self::fromArray($type) : LinkArguments::open();
	}

	private static function fromArray(Type $type): LinkArguments
	{
		$arrays = $type->getConstantArrays();
		if (count($arrays) !== 1 || $arrays[0]->getOptionalKeys() !== []) {
			return LinkArguments::open();
		}

		$positional = [];
		$named = [];
		$values = $arrays[0]->getValueTypes();
		foreach ($arrays[0]->getKeyTypes() as $index => $key) {
			$name = $key->getValue();
			if (is_int($name)) {
				$positional[$name] = $values[$index];
			} else {
				$named[$name] = $values[$index];
			}
		}

		return LinkArguments::known($positional, $named);
	}

}
