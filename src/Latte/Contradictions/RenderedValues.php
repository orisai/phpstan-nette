<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Contradictions;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\RendererVariables;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_key_exists;
use function in_array;
use function ksort;
use function strpos;
use const SORT_STRING;

/**
 * The values the renders of a template give to its variables, each with the code giving it.
 *
 * @phpstan-type Value array{type: Type, from: string, factory: bool}
 * @phpstan-import-type Way from RendererVariables
 */
final class RenderedValues
{

	private RendererVariables $rendererVariables;

	private FactoryProvidedVars $factoryProvidedVars;

	private ContextResolver $contextResolver;

	private TemplateEdgeIndex $index;

	private TypeStringResolver $typeStringResolver;

	/** @var array{string, list<Way>}|null */
	private ?array $ways = null;

	public function __construct(
		RendererVariables $rendererVariables,
		FactoryProvidedVars $factoryProvidedVars,
		ContextResolver $contextResolver,
		TemplateEdgeIndex $index,
		TypeStringResolver $typeStringResolver
	)
	{
		$this->rendererVariables = $rendererVariables;
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->contextResolver = $contextResolver;
		$this->index = $index;
		$this->typeStringResolver = $typeStringResolver;
	}

	/**
	 * @param bool $undeclared whether to leave out the renders whose template class declares the variables
	 * @return array{values: list<Value>, complete: bool} `complete`: whether no other value may get to the variable
	 */
	public function of(string $projectRelativePath, string $name, bool $undeclared = false): array
	{
		/** @var array<string, Value> $values */
		$values = [];
		$complete = true;
		foreach ($this->waysTo($projectRelativePath) as $way) {
			if ($undeclared && $way['declares'] !== null) {
				continue;
			}

			$complete = $complete
				&& $way['sure']
				&& !$way['open']
				&& !$this->rendererVariables->isWrittenOutside($way['class'], $name);
			if (!array_key_exists($name, $way['variables'])) {
				$value = $this->ofFactory($projectRelativePath, $name, $way['class']);
				if ($value !== null) {
					$values[$value['from']] = $value;
				}

				continue;
			}

			$complete = $complete && $way['variables'][$name] !== null;
			foreach ($way['variables'][$name] ?? [] as $from => $description) {
				$type = ScopeValueTyper::stated($description, $this->typeStringResolver);
				$values[$from] = [
					'type' => isset($values[$from]) ? TypeCombinator::union($values[$from]['type'], $type) : $type,
					'from' => $from,
					'factory' => false,
				];
			}
		}

		ksort($values, SORT_STRING);
		$list = [];
		foreach ($values as $value) {
			$list[] = $value;
		}

		return ['values' => $list, 'complete' => $complete];
	}

	/**
	 * What the templates including or extending the template hand on under the name.
	 *
	 * @return list<Type>
	 */
	public function handedOn(string $projectRelativePath, string $name): array
	{
		$types = [];
		foreach ($this->index->incomingEdges($projectRelativePath) as $edge) {
			$site = $edge['site'];
			if ($site->getKind() === IncludeTarget::KIND_DISCOVERY) {
				continue;
			}

			$type = strpos($site->getArgsSource(), $name) === false && $site->getProvided() === null
				? $this->contextResolver->outgoingContextFor($edge['includer'])->getVars()[$name] ?? null
				: 'mixed';
			if ($type !== null) {
				$types[] = $type === 'mixed' ? new MixedType() : $this->typeStringResolver->resolve($type);
			}
		}

		return $types;
	}

	/**
	 * What Nette's template factory gives to the variable.
	 *
	 * @return Value|null
	 */
	private function ofFactory(string $projectRelativePath, string $name, string $rendererClass): ?array
	{
		if (!in_array(
			$rendererClass,
			$this->factoryProvidedVars->factoryRendererClassesFor($projectRelativePath),
			true,
		)) {
			return null;
		}

		if (in_array($name, FactoryProvidedVars::RENDERER_IDENTITY_VARIABLES, true)) {
			if (!in_array(
				$rendererClass,
				$this->factoryProvidedVars->rendererClassesFor($projectRelativePath, $name),
				true,
			)) {
				return null;
			}

			$type = new ObjectType($rendererClass);
		} else {
			$provided = $this->factoryProvidedVars->resolveFor($projectRelativePath)[$name] ?? null;
			if ($provided === null || $provided['certainty'] !== Certainty::HAPPENS) {
				return null;
			}

			$type = $this->typeStringResolver->resolve($provided['type']);
		}

		return ['type' => $type, 'from' => 'the template factory for ' . $rendererClass, 'factory' => true];
	}

	/**
	 * @return list<Way>
	 */
	private function waysTo(string $projectRelativePath): array
	{
		if ($this->ways === null || $this->ways[0] !== $projectRelativePath) {
			$this->ways = [$projectRelativePath, $this->rendererVariables->waysTo($projectRelativePath)];
		}

		return $this->ways[1];
	}

}
