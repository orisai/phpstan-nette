<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Rule;

use Nette\Application\IPresenterFactory;
use Nette\Application\UI\TemplateFactory;
use Nette\Bridges\ApplicationLatte\ILatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory as BridgeTemplateFactory;
use Nette\DI\Container;
use OriPhpstan\Nette\Configuration\Configuration;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Support\ContainerLoader;
use OriPhpstan\Nette\Support\ContainerServices;
use OriPhpstan\Nette\Support\MissingContainerService;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Throwable;
use function get_class;
use function implode;
use function interface_exists;
use function is_array;
use function realpath;
use function sprintf;

/**
 * What the analysis leaves out as no container of a configured loader gives the service it reads, reported once.
 *
 * @phpstan-import-type NetteConfig from Configuration
 *
 * @implements Rule<CollectedDataNode>
 */
final class ContainerContentsRule implements Rule
{

	public const IDENTIFIER = 'orisai.nette.containerLoader.missingService';

	public const FAILED_IDENTIFIER = 'orisai.nette.containerLoader.failed';

	/** @var NetteConfig */
	private array $config;

	private ContainerLoader $containerLoader;

	public function __construct(
		ConfigurationGuard $guard,
		Configuration $configuration,
		ContainerLoader $containerLoader
	)
	{
		$guard->validate();
		$this->config = $configuration->toArray();
		$this->containerLoader = $containerLoader;
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$errors = [];
		foreach ($this->needed() as $file => $services) {
			try {
				$containers = $this->containerLoader->load($file);
			} catch (Throwable $e) {
				$errors[] = RuleErrorBuilder::message(sprintf('The container loader threw: %s', $e->getMessage()))
					->identifier(self::FAILED_IDENTIFIER)
					->tip(sprintf('Left out: %s.', implode('; ', self::leftOut($services))))
					->file($file)
					->line(1)
					->build();

				continue;
			}

			$containers = $containers instanceof Container ? ['default' => $containers] : $containers;
			foreach ($services as $type => $leftOut) {
				$reasons = self::missing(is_array($containers) ? $containers : [], $type);
				if ($reasons === null) {
					continue;
				}

				$errors[] = RuleErrorBuilder::message(sprintf(
					'The container loader gives no %s: %s.',
					$type,
					implode('; ', $leftOut),
				))
					->identifier(self::IDENTIFIER)
					->tip(implode("\n", $reasons))
					->file($file)
					->line(1)
					->build();
			}
		}

		return $errors;
	}

	/**
	 * @return array<string, non-empty-array<class-string, non-empty-list<string>>> loader file => type of a service => what is
	 *   left out without it
	 */
	private function needed(): array
	{
		$latte = $this->config['latte'];
		$asked = [];
		$dicLoader = $this->config['dic']['containerLoader'];
		if ($dicLoader !== null && $this->config['link']['enabled']) {
			$asked[] = [$dicLoader, IPresenterFactory::class, 'links to presenters are not checked'];
		}

		if ($dicLoader !== null && $latte['enabled'] && $latte['engineLoader'] === null) {
			$asked[] = [$dicLoader, ILatteFactory::class, 'the filters, functions and tags of your Latte engine are not known'];
		}

		$latteLoader = $latte['enabled'] ? $latte['templateFactoryContainerLoader'] : null;
		if ($latteLoader !== null) {
			$asked[] = [
				$latteLoader,
				TemplateFactory::class,
				'the template class and the variables the template factory sets are not known',
			];
			if ($latte['discovery']['enabled']) {
				$asked[] = [$latteLoader, IPresenterFactory::class, 'templates are not linked to presenters'];
			}
		}

		$needed = [];
		foreach ($asked as [$file, $type, $leftOut]) {
			$path = realpath($file);
			if ($path !== false && interface_exists($type)) {
				$needed[$path][$type][] = $leftOut;
			}
		}

		return $needed;
	}

	/**
	 * @param array<class-string, non-empty-list<string>> $services
	 * @return list<string>
	 */
	private static function leftOut(array $services): array
	{
		$all = [];
		foreach ($services as $leftOut) {
			$all = [...$all, ...$leftOut];
		}

		return $all;
	}

	/**
	 * @param array<mixed> $containers
	 * @param class-string $type
	 * @return list<string>|null why each container gives no service of the type, null where one gives it
	 */
	private static function missing(array $containers, string $type): ?array
	{
		$reasons = [];
		foreach ($containers as $profile => $container) {
			if (!$container instanceof Container) {
				continue;
			}

			$reason = self::reason($container, $type);
			if ($reason === null) {
				return null;
			}

			$reasons[] = sprintf("Container '%s': %s.", $profile, $reason);
		}

		return $reasons === [] ? ['The loader returns no Nette\DI\Container.'] : $reasons;
	}

	/**
	 * @param class-string $type
	 */
	private static function reason(Container $container, string $type): ?string
	{
		try {
			$service = ContainerServices::get($container, $type);
			if ($service instanceof ILatteFactory) {
				$service->create();
			}
		} catch (MissingContainerService $e) {
			return $e->getMessage();
		} catch (Throwable $e) {
			return sprintf('%s::create() threw: %s', $type, $e->getMessage());
		}

		return $type === TemplateFactory::class && !$service instanceof BridgeTemplateFactory
			? sprintf('its service is %s, which is not a %s', get_class($service), BridgeTemplateFactory::class)
			: null;
	}

}
