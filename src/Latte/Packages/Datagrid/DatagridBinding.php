<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Packages\Datagrid;

use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use OriPhpstan\Trace\Support\SentText;
use function array_values;
use function is_array;
use function is_bool;
use function is_string;
use function json_decode;
use function json_encode;
use function sprintf;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The include edges a call handing the grid a template path gives the template: per include site of the grid's
 * templates, what the site passes, typed by the model and the variables bound with the path.
 *
 * @phpstan-type Provided array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null}
 * @phpstan-type BindingEdge array{template: string, target: string, provided: Provided}
 */
final class DatagridBinding
{

	private function __construct()
	{
	}

	/**
	 * @param list<DatagridModel::SITE_*> $sites
	 * @param string $templates the directory of the grid's templates, project-relative
	 * @param string $receiver the type of the object the call is made on
	 * @param list<array{string, string, bool}>|null $variables the variables bound with the path, by name with their
	 *        type and whether they may be missing; null for variables not known
	 * @return list<BindingEdge>
	 */
	public static function edges(
		DatagridModel $model,
		array $sites,
		string $templates,
		string $receiver,
		?array $variables,
		string $call
	): array
	{
		$edges = [];
		foreach ($sites as $site) {
			foreach ($model->sites()[$site] as $include) {
				$edges[] = [
					'template' => $templates . '/' . $include['template'],
					'target' => $include['target'],
					'provided' => self::provided(
						$model->argumentsOf($site),
						$include['literals'],
						$receiver,
						$variables,
						$call,
					),
				];
			}
		}

		return $edges;
	}

	/**
	 * @param list<BindingEdge> $edges
	 */
	public static function encode(array $edges): string
	{
		return json_encode(
			SentText::encode($edges),
			JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
		);
	}

	/**
	 * @return list<BindingEdge> none for a payload of another shape
	 */
	public static function decode(string $payload): array
	{
		$decoded = SentText::decode(json_decode($payload, true));
		if (!is_array($decoded)) {
			return [];
		}

		foreach ($decoded as $edge) {
			if (
				!is_array($edge)
				|| !is_string($edge['template'] ?? null)
				|| !is_string($edge['target'] ?? null)
				|| !is_array($edge['provided'] ?? null)
				|| !is_array($edge['provided']['vars'] ?? null)
				|| !is_array($edge['provided']['maybe'] ?? null)
				|| !is_bool($edge['provided']['open'] ?? null)
			) {
				return [];
			}
		}

		/** @var list<BindingEdge> $edges */
		$edges = array_values($decoded);

		return $edges;
	}

	/**
	 * @param array{before: array<string, string>, after: array<string, string>, maybe: array<string, string>} $arguments
	 * @param array<string, string> $literals
	 * @param list<array{string, string, bool}>|null $variables
	 * @return Provided
	 */
	private static function provided(
		array $arguments,
		array $literals,
		string $receiver,
		?array $variables,
		string $call
	): array
	{
		$vars = [];
		$maybe = [];
		$opener = null;
		foreach ($arguments['before'] + $literals as $name => $type) {
			$vars[$name] = $type === DatagridModel::TYPE_RECEIVER ? $receiver : $type;
		}

		if ($variables === null) {
			$opener = sprintf('passes the variables handed to %s(), which are not known', $call);
			foreach ($vars as $name => $_) {
				$vars[$name] = 'mixed';
			}
		}

		foreach ($variables ?? [] as [$name, $type, $isMaybe]) {
			if (!$isMaybe) {
				$vars[$name] = $type;
				unset($maybe[$name]);
			} elseif (isset($vars[$name])) {
				$vars[$name] = DeclarationInjector::flatUnion([$vars[$name], $type]);
			} else {
				$maybe[$name] = [$type, sprintf('is handed to %s() on some paths only', $call)];
			}
		}

		foreach ($arguments['after'] as $name => $type) {
			$vars[$name] = $type;
			unset($maybe[$name]);
		}

		foreach ($arguments['maybe'] as $name => $type) {
			if (!isset($vars[$name])) {
				$maybe[$name] = [$type, 'passes it on some renders only'];
			}
		}

		return [
			'vars' => $vars,
			'maybe' => $maybe,
			'open' => false,
			'opener' => $opener ?? "passes the variables of the grid's template, which the analysis does not model",
		];
	}

}
