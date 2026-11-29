<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Configuration;

use Latte\Engine;
use OriPhpstan\Nette\Configuration\ConfigurationCheck;
use OriPhpstan\Nette\Configuration\InvalidConfiguration;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;
use function array_keys;
use function in_array;
use function is_array;
use function sprintf;
use function version_compare;

final class LatteConfigurationCheck implements ConfigurationCheck
{

	private const FORMULAS = [
		'vendor-two-candidate',
		'vendor-layout-walk',
		'samedir-single',
		'dirname-lcfirst',
		'dirname-templates-lcfirst',
		'dirname-templates-lcfirst-fallback',
		'dirname-property-lcfirst',
	];

	private const FORMULA_OPTIONS = ['formula', 'sharedFallback', 'nameProperty'];

	private const REQUIRED_FORMULA_OPTIONS = [
		'dirname-templates-lcfirst-fallback' => 'sharedFallback',
		'dirname-property-lcfirst' => 'nameProperty',
	];

	/** @var list<string> */
	private array $fileExtensions;

	private ProjectInstalledVersions $installedVersions;

	/**
	 * @param list<string> $fileExtensions
	 */
	public function __construct(array $fileExtensions, ProjectInstalledVersions $installedVersions)
	{
		$this->fileExtensions = $fileExtensions;
		$this->installedVersions = $installedVersions;
	}

	public function check(array $config): void
	{
		$latte = $config['latte'];
		if ($latte['enabled'] && !in_array('latte', $this->fileExtensions, true)) {
			throw new InvalidConfiguration('orisai.nette.latte.enabled requires "latte" in fileExtensions.');
		}

		if ($latte['narrowing']['enabled'] && !$latte['enabled']) {
			throw new InvalidConfiguration('orisai.nette.latte.narrowing.enabled requires orisai.nette.latte.enabled.');
		}

		if ($latte['enabled']) {
			$this->checkVersionPairs();
		}

		InvalidConfiguration::assertReadableFile('latte.engineLoader', $latte['engineLoader']);
		InvalidConfiguration::assertReadableFile(
			'latte.templateFactoryContainerLoader',
			$latte['templateFactoryContainerLoader'],
		);

		foreach ($latte['discovery']['formulas'] as $class => $formula) {
			$options = is_array($formula) ? $formula : ['formula' => $formula];
			$name = $options['formula'] ?? null;
			if (!in_array($name, self::FORMULAS, true)) {
				throw new InvalidConfiguration(sprintf(
					'orisai.nette.latte.discovery.formulas: unknown formula "%s" for %s.',
					(string) $name,
					$class,
				));
			}

			foreach (array_keys($options) as $option) {
				if (!in_array($option, self::FORMULA_OPTIONS, true)) {
					throw new InvalidConfiguration(sprintf(
						'orisai.nette.latte.discovery.formulas: unknown option "%s" for %s.',
						$option,
						$class,
					));
				}
			}

			$required = self::REQUIRED_FORMULA_OPTIONS[$name] ?? null;
			if ($required !== null && !isset($options[$required])) {
				throw new InvalidConfiguration(sprintf(
					'orisai.nette.latte.discovery.formulas: formula "%s" for %s requires option "%s".',
					$name,
					$class,
					$required,
				));
			}
		}
	}

	// UIExtension exists from nette/application 3.1.6 and FormsExtension from nette/forms 3.1.7;
	// application 3.2.0-3.2.6 and forms 3.2.0-3.2.6 declare a conflict with Latte 3.1.
	private function checkVersionPairs(): void
	{
		$latte = $this->installedVersions->getVersion('latte/latte') ?? Engine::VERSION;
		if (!ShapeFamily::supports($latte)) {
			throw new InvalidConfiguration(sprintf(
				'orisai.nette.latte.enabled requires a supported latte/latte version (%s); installed %s.',
				ShapeFamily::SUPPORTED_LINES,
				$this->prettyVersion('latte/latte') ?? $latte,
			));
		}

		if (self::isBelow($latte, '3.0.0')) {
			return;
		}

		$forms = $this->installedVersions->getVersion('nette/forms');
		$application = $this->installedVersions->getVersion('nette/application');

		if ($forms !== null && self::isBelow($forms, '3.1.7')) {
			throw new InvalidConfiguration(
				sprintf(
					'Latte 3 requires nette/forms >= 3.1.7 (FormsExtension); installed %s.',
					$this->prettyVersion('nette/forms') ?? $forms,
				),
			);
		}

		if ($application !== null && self::isBelow($application, '3.1.6')) {
			throw new InvalidConfiguration(
				sprintf(
					'Latte 3 requires nette/application >= 3.1.6 (UIExtension); installed %s.',
					$this->prettyVersion('nette/application') ?? $application,
				),
			);
		}

		if (
			!self::isBelow($latte, '3.1.0')
			&& (
				($forms !== null && self::isBelow($forms, '3.2.7'))
				|| ($application !== null && self::isBelow($application, '3.2.7'))
			)
		) {
			throw new InvalidConfiguration(sprintf(
				'Latte 3.1 requires nette/forms >= 3.2.7 and nette/application >= 3.2.7; installed %s/%s.',
				$this->prettyVersion('nette/forms') ?? $forms ?? 'none',
				$this->prettyVersion('nette/application') ?? $application ?? 'none',
			));
		}
	}

	private function prettyVersion(string $package): ?string
	{
		return $this->installedVersions->getPrettyVersion($package);
	}

	private static function isBelow(string $version, string $minimum): bool
	{
		return version_compare($version, $minimum) < 0;
	}

}
