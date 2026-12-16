<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteLink;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\LatteComponent\TemplateRenderers;
use OriPhpstan\Nette\Link\Destination\LinkContext;
use OriPhpstan\Nette\Link\LinkArgumentReader;
use OriPhpstan\Nette\Link\LinkArguments;
use OriPhpstan\Nette\Link\LinkReadings;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use function array_values;
use function in_array;

/**
 * Judges the links of a template per class rendering it: `{link}` and `n:href` through the control, `{plink}` through
 * the presenter.
 *
 * @implements Rule<StaticCall>
 */
final class TemplateLinkRule implements Rule
{

	/** The helper each link tag is compiled to, with the template variable of its linking object. */
	private const HELPERS = [
		'uilink' => 'control',
		'uipresenterlink' => 'presenter',
		'presenterislinkcurrent' => 'presenter',
		'uiislinkcurrent' => 'presenter',
	];

	/** The helpers of `isLinkCurrent()` and `{ifCurrent}`, which only compare the link with the current request. */
	private const TESTS = ['presenterislinkcurrent', 'uiislinkcurrent'];

	private TemplateRenderers $renderers;

	private LinkReadings $readings;

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		TemplateRenderers $renderers,
		LinkReadings $readings,
		ReflectionProvider $reflectionProvider
	)
	{
		$guard->validate();
		$this->renderers = $renderers;
		$this->readings = $readings;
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
		$variable = self::HELPERS[$helper] ?? null;
		$arguments = array_values($node->getArgs());
		if ($variable === null || $arguments === []) {
			return [];
		}

		$destinations = [];
		foreach ($scope->getType($arguments[0]->value)->getConstantStrings() as $constant) {
			$destinations[] = $constant->getValue();
		}

		if ($destinations === []) {
			return [];
		}

		$readers = [];
		foreach ($this->renderers->classesOf($scope, $variable) as $class) {
			$reflection = $this->reflectionProvider->getClass($class);
			$readers[] = [$reflection->is(
				Presenter::class,
			) ? LinkContext::PRESENTER : LinkContext::COMPONENT, $reflection];
		}

		if ($readers === []) {
			if ($variable !== 'presenter') {
				return [];
			}

			$readers[] = [LinkContext::PRESENTER, null];
		}

		return $this->readings->judge(
			$node,
			$readers,
			$destinations,
			$helper === 'uiislinkcurrent' ? LinkArguments::open() : LinkArgumentReader::component($arguments, $scope),
			in_array($helper, self::TESTS, true),
			$scope,
		);
	}

}
