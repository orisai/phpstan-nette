<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteLink;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\LatteComponent\TemplateRenderers;
use OriPhpstan\Nette\Link\Destination\DestinationValues;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\LinkArgumentReader;
use OriPhpstan\Nette\Link\LinkFinding;
use OriPhpstan\Nette\Link\LinkReadings;
use OriPhpstan\Nette\Link\UnjudgedReading;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_diff;
use function array_diff_key;
use function array_map;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function sprintf;

/**
 * Judges the links of a template per class rendering it: `{link}` and `n:href` through the control, `{plink}` through
 * the presenter.
 *
 * @implements Rule<StaticCall>
 */
final class TemplateLinkRule implements Rule
{

	/** The helper each link tag is compiled to, with whether the presenter makes the link instead of the renderer. */
	private const HELPERS = [
		'uilink' => false,
		'uipresenterlink' => true,
		'presenterislinkcurrent' => true,
		'uiislinkcurrent' => true,
		'uiislinkcurrentnamed' => true,
	];

	/** The helpers of `isLinkCurrent()` and `{ifCurrent}`, which only compare the link with the current request. */
	private const TESTS = ['presenterislinkcurrent', 'uiislinkcurrent', 'uiislinkcurrentnamed'];

	private TemplateRenderers $renderers;

	private LinkReadings $readings;

	private DestinationValues $destinations;

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	private bool $unparsedDestinations;

	/**
	 * @param bool $unparsedDestinations whether isLinkCurrent() skips the destination's URL parts
	 */
	public function __construct(
		ConfigurationGuard $guard,
		TemplateRenderers $renderers,
		LinkReadings $readings,
		DestinationValues $destinations,
		ReflectionProvider $reflectionProvider,
		bool $unparsedDestinations
	)
	{
		$this->unparsedDestinations = $unparsedDestinations;
		$guard->validate();
		$this->renderers = $renderers;
		$this->readings = $readings;
		$this->destinations = $destinations;
		$this->reflectionProvider = $reflectionProvider;
		$this->enabled = $guard->isLinkEnabled() && $guard->isLatteEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	/**
	 * @param StaticCall $node
	 * @param Scope&DependencyTracker $scope
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->class instanceof Name
			|| $node->class->toString() !== Helpers::class
			|| !$node->name instanceof Identifier
			|| !TemplatePath::is($scope->getFile())
		) {
			return [];
		}

		$helper = $node->name->toLowerString();
		$ofPresenter = self::HELPERS[$helper] ?? null;
		$arguments = array_values($node->getArgs());
		if ($ofPresenter === null || $arguments === []) {
			return [];
		}

		if ($helper === 'uiislinkcurrentnamed') {
			$unknown = $this->unknownNamedArgument($arguments[0]->value);
			if ($unknown !== null) {
				return [
					RuleErrorBuilder::message(sprintf(
						'{ifCurrent} passes named argument \'%s\', which isLinkCurrent() does not take: PHP throws an Error.',
						$unknown,
					))
						->identifier(LinkReadings::PREFIX . LinkFinding::IF_CURRENT_NAMED_ARGUMENT)
						->line($node->getStartLine())
						->tip('Pass the arguments in an array: {ifCurrent Product:show [id => 5]}.')
						->build(),
				];
			}

			$arguments = array_slice($arguments, 1);
		}

		$destinationType = $scope->getType($arguments[0]->value);
		if ($destinationType->isNull()->yes() || $destinationType->isString()->no()) {
			return [];
		}

		$values = $this->destinations->of($arguments[0]->value, $scope);
		if ($values === null) {
			return [self::dynamic($node)];
		}

		[$destinations, $assumptions] = $values;
		$readers = $this->readers($this->renderers->linkingClassesOf($scope), $ofPresenter);
		$possibleReaders = $this->readers($this->renderers->possiblyLinkingClassesOf($scope), $ofPresenter);
		$roots = $this->renderers->rootsWithoutRenderer($scope);
		if ($ofPresenter && ($readers === [] || $roots !== [])) {
			$readers[''] = [LinkContext::PRESENTER, null];
		}

		if ($readers === [] && $possibleReaders === []) {
			return $this->unknownControl($node, $destinations, $scope, $roots);
		}

		$test = in_array($helper, self::TESTS, true);
		$linkArguments = LinkArgumentReader::component($arguments, $scope);
		$unparsed = $test && $this->unparsedDestinations ? 'isLinkCurrent' : null;
		$errors = $readers === []
			? []
			: $this->readings->judge(
				$node,
				array_values($readers),
				$destinations,
				$linkArguments,
				$test,
				$scope,
				$unparsed,
				null,
				$assumptions,
			);

		$possibleReaders = array_diff_key($possibleReaders, $readers);
		if ($possibleReaders !== []) {
			$messages = array_map(static fn (IdentifierRuleError $error): string => $error->getMessage(), $errors);
			$possible = $this->readings->judge(
				$node,
				array_values($possibleReaders),
				$destinations,
				$linkArguments,
				$test,
				$scope,
				$unparsed,
				TemplateEdgeIndex::POSSIBLE_TIP,
				$assumptions,
			);
			foreach ($possible as $error) {
				if (!in_array($error->getMessage(), $messages, true)) {
					$errors[] = $error;
				}
			}
		}

		return $ofPresenter || $roots === []
			? $errors
			: array_merge($errors, $this->unknownControl($node, $destinations, $scope, $roots));
	}

	/**
	 * @param list<string> $classes
	 * @return array<string, array{LinkContext::*, ClassReflection|null}> class => the context it links in, empty for any presenter
	 */
	private function readers(array $classes, bool $ofPresenter): array
	{
		/** @var array<string, array{LinkContext::*, ClassReflection|null}> $readers */
		$readers = [];
		foreach ($classes as $class) {
			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(Presenter::class)) {
				$readers[$class] = [LinkContext::PRESENTER, $reflection];
			} elseif ($ofPresenter) {
				$readers[''] = [LinkContext::PRESENTER, null];
			} else {
				$readers[$class] = [LinkContext::COMPONENT, $reflection];
			}
		}

		return $readers;
	}

	/**
	 * The first name of `{ifCurrent}`'s named arguments isLinkCurrent() declares no parameter of.
	 */
	private function unknownNamedArgument(Expr $names): ?string
	{
		$declared = [];
		foreach ($this->reflectionProvider->getClass(Presenter::class)->getNativeMethod(
			'isLinkCurrent',
		)->getVariants() as $variant) {
			foreach ($variant->getParameters() as $parameter) {
				$declared[] = $parameter->getName();
			}
		}

		foreach ($names instanceof Array_ ? $names->items : [] as $item) {
			if ($item->value instanceof String_ && !in_array($item->value->value, $declared, true)) {
				return $item->value->value;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $destinations
	 * @param list<string> $roots the templates no renderer is known of
	 * @return list<IdentifierRuleError>
	 */
	private function unknownControl(Node $node, array $destinations, Scope $scope, array $roots): array
	{
		foreach ($destinations as $destination) {
			if ($destination === 'this') {
				continue;
			}

			$reading = UnjudgedReading::control($destination);
			$builder = RuleErrorBuilder::message($reading->getMessage())
				->identifier(LinkReadings::PREFIX . $reading->getKind())
				->line($node->getStartLine());
			$others = array_values(array_diff($roots, [$this->renderers->templateOf($scope)]));
			if ($others !== []) {
				$builder->addTip(sprintf(
					'No renderer is known of \'%s\'%s, through which the template is reached.',
					$others[0],
					count($others) > 1 ? sprintf(' and %d more', count($others) - 1) : '',
				));
			}

			foreach ($reading->getTips() as $tip) {
				$builder->addTip($tip);
			}

			return [$builder->build()];
		}

		return [];
	}

	private static function dynamic(Node $node): IdentifierRuleError
	{
		return RuleErrorBuilder::message(
			'The destination of a template link is not a constant string: the link is not checked.',
		)
			->identifier(LinkReadings::PREFIX . LinkFinding::DYNAMIC_DESTINATION)
			->line($node->getStartLine())
			->tip(DestinationValues::TIP)
			->build();
	}

}
