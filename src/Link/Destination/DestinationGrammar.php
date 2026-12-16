<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

use function explode;
use function in_array;
use function preg_match;
use function rtrim;
use function sprintf;
use function strrpos;
use function strtr;
use function substr;
use function version_compare;

/**
 * Reads a destination as the installed nette/application does, before any class is looked at.
 */
final class DestinationGrammar
{

	private const DESTINATION = '~^ (?<absolute>//)?+ (?<path>[^!?#]++) (?<signal>!)?+ (?<query>\?[^#]*)?+ (?<fragment>\#.*)?+ $~x';

	private const GENERATOR_31 = '~^([\w:]+):(\w*+)(#.*)?()$~D';

	private bool $since32;

	/**
	 * @param string $applicationVersion the installed nette/application
	 */
	public function __construct(string $applicationVersion)
	{
		$this->since32 = version_compare($applicationVersion, '3.2.0', '>=');
	}

	/**
	 * @param LinkContext::* $context
	 * @return Destination|DestinationProblem
	 */
	public function parse(string $destination, string $context)
	{
		if ($context === LinkContext::GENERATOR && !$this->since32) {
			return self::generator31($destination);
		}

		if (preg_match(self::DESTINATION, $destination, $matches) !== 1) {
			return new DestinationProblem(
				DestinationProblem::INVALID,
				sprintf('Link destination \'%s\' is not valid.', $destination),
			);
		}

		$path = $matches['path'];
		$query = ($matches['query'] ?? '') !== '';
		$signal = ($matches['signal'] ?? '') !== '';

		if ($context === LinkContext::COMPONENT || $signal) {
			if ($context === LinkContext::GENERATOR) {
				return new DestinationProblem(
					DestinationProblem::INVALID,
					sprintf(
						'Signal link \'%s\' needs a component: LinkGenerator links only presenter actions.',
						$destination,
					),
				);
			}

			return self::signal($destination, rtrim($path, '!'), $context, $query);
		}

		if ($path[0] === '@' && $this->since32) {
			return Destination::alias(substr($path, 1), $query);
		}

		[$presenter, $action] = self::splitName($path);
		if ($presenter === '') {
			if ($context === LinkContext::GENERATOR) {
				return new DestinationProblem(
					DestinationProblem::INVALID,
					sprintf(
						'Link destination \'%s\' names no presenter: LinkGenerator needs \'Presenter:action\'.',
						$destination,
					),
				);
			}

			return Destination::action(null, $path === 'this' ? null : $action, $query);
		}

		if ($presenter[0] === ':' && substr($presenter, 1) === '') {
			return new DestinationProblem(
				DestinationProblem::INVALID,
				sprintf('Link destination \'%s\' names no presenter after the leading colon.', $destination),
			);
		}

		return Destination::action($presenter, $action, $query);
	}

	/**
	 * @return Destination|DestinationProblem
	 */
	private static function generator31(string $destination)
	{
		if (preg_match(self::GENERATOR_31, $destination, $matches) !== 1) {
			return new DestinationProblem(
				DestinationProblem::INVALID,
				sprintf(
					'Link destination \'%s\' is not valid for LinkGenerator, which takes \'Presenter:action\' with an optional fragment.',
					$destination,
				),
			);
		}

		if ($matches[1][0] === ':') {
			return new DestinationProblem(
				DestinationProblem::INVALID,
				sprintf(
					'Link destination \'%s\' starts with a colon, which LinkGenerator of nette/application 3.1 refuses.',
					$destination,
				),
			);
		}

		return Destination::action(':' . $matches[1], $matches[2], false);
	}

	/**
	 * @param LinkContext::* $context
	 * @return Destination|DestinationProblem
	 */
	private static function signal(string $destination, string $path, string $context, bool $query)
	{
		[$componentPath, $signal] = self::splitName($path);
		if ($componentPath !== '') {
			$names = explode('-', strtr($componentPath, ':', '-'));
			if (in_array('', $names, true)) {
				return $context === LinkContext::COMPONENT && $componentPath[0] === ':'
					? new DestinationProblem(
						DestinationProblem::COMPONENT_LINKS_PRESENTER,
						sprintf(
							'Link destination \'%s\' names a presenter, but a component other than a presenter links only signals.',
							$destination,
						),
					)
					: new DestinationProblem(
						DestinationProblem::INVALID,
						sprintf('Link destination \'%s\' names a component with an empty name.', $destination),
					);
			}
		}

		if ($signal === '') {
			return new DestinationProblem(
				DestinationProblem::INVALID,
				sprintf('Link destination \'%s\' names an empty signal.', $destination),
			);
		}

		return Destination::signal($componentPath, $signal, $query);
	}

	/**
	 * Nette\Application\Helpers::splitName().
	 *
	 * @return array{string, string}
	 */
	private static function splitName(string $name): array
	{
		$position = strrpos($name, ':');

		return $position === false
			? ['', $name]
			: [substr($name, 0, $position), substr($name, $position + 1)];
	}

}
