<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Rule;

use Nette\Application\LinkGenerator;
use Nette\Application\UI\Component;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Link\Destination\DestinationValues;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\LinkArgumentReader;
use OriPhpstan\Nette\Link\LinkFinding;
use OriPhpstan\Nette\Link\LinkReadings;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use function count;
use function sprintf;

/**
 * Judges the links PHP code makes through a presenter, a component or LinkGenerator.
 *
 * @implements MultipleNodeTypesRule<MethodCall|NullsafeMethodCall>
 */
final class LinkCallRule implements MultipleNodeTypesRule
{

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
	private const UNPARSED = ['forward' => 'forward', 'islinkcurrent' => 'isLinkCurrent'];

	private LinkReadings $readings;

	private DestinationValues $destinations;

	private bool $enabled;

	private bool $unparsedDestinations;

	/**
	 * @param bool $unparsedDestinations whether forward() and isLinkCurrent() skip the destination's URL parts
	 */
	public function __construct(
		ConfigurationGuard $guard,
		LinkReadings $readings,
		DestinationValues $destinations,
		bool $unparsedDestinations
	)
	{
		$guard->validate();
		$this->readings = $readings;
		$this->destinations = $destinations;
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
			$readers = [[LinkContext::GENERATOR, null]];
		} elseif ((new ObjectType(Component::class))->isSuperTypeOf($receiver)->yes()) {
			$context = LinkContext::COMPONENT;
			$readers = [];
			foreach ($receiver->getObjectClassReflections() as $class) {
				if ($class->is(Presenter::class)) {
					$readers[] = [LinkContext::PRESENTER, $class];
				} elseif ((new ObjectType($class->getName()))->isSuperTypeOf(new ObjectType(Presenter::class))->yes()) {
					$readers[] = [LinkContext::PRESENTER, $class];
					$readers[] = [LinkContext::COMPONENT, $class];
				} else {
					$readers[] = [LinkContext::COMPONENT, $class];
				}
			}

			if ($readers === []) {
				return []; // @codeCoverageIgnore a component type names its classes
			}
		} else {
			return [];
		}

		$arguments = self::callArguments($node->getArgs());
		if ($arguments === null || $arguments === []) {
			return [];
		}

		if ($arguments[0]->unpack) {
			return [self::dynamic($node, $method)];
		}

		$destinationType = $scope->getType($arguments[0]->value);
		if ($destinationType->isNull()->yes() || $destinationType->isString()->no()) {
			return [];
		}

		$values = $this->destinations->of($arguments[0]->value, $scope);
		if ($values === null) {
			return [self::dynamic($node, $method)];
		}

		[$destinations, $assumptions] = $values;
		$linkArguments = $context === LinkContext::GENERATOR
			? LinkArgumentReader::generator($arguments, $scope)
			: LinkArgumentReader::component($arguments, $scope);

		return $this->readings->judge(
			$node,
			$readers,
			$destinations,
			$linkArguments,
			self::METHODS[$method],
			$scope,
			$this->unparsedDestinations && isset(self::UNPARSED[$method]) ? self::UNPARSED[$method] : null,
			null,
			$assumptions,
		);
	}

	private static function dynamic(Node $node, string $method): IdentifierRuleError
	{
		return RuleErrorBuilder::message(
			sprintf('The destination of %s() is not a constant string: the link is not checked.', $method),
		)
			->identifier(LinkReadings::PREFIX . LinkFinding::DYNAMIC_DESTINATION)
			->line($node->getStartLine())
			->tip(DestinationValues::TIP)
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

		return $ordered;
	}

}
