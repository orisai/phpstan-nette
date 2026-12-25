<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;

/**
 * Asks the trace of the body a scope is in for the forms its locals and calls hold.
 */
final class BodyReads
{

	private FormShapes $shapes;

	private FormShapeCache $cache;

	public function __construct(FormShapes $shapes, FormShapeCache $cache)
	{
		$this->shapes = $shapes;
		$this->cache = $cache;
	}

	/**
	 * @param string $name a local or FormShapes::RESULT
	 * @param int $at the file offset of the local, or of the end of the call
	 */
	public function read(string $name, int $at, Scope $scope): ?LocalAnswer
	{
		if (!$scope->isInClass()) {
			$function = $scope->getFunction();

			return $this->replayed(
				$function === null
					? $this->shapes->script($scope->getFile(), $name, $at)
					: $this->shapes->functionLocal($scope->getFile(), $function->getName(), $name, $at),
			);
		}

		$class = $scope->getClassReflection();
		$function = $scope->getFunction();
		if ($class->isAnonymous() || !$function instanceof MethodReflection) {
			return null;
		}

		return $this->replayed($this->shapes->local($class->getName(), $function->getName(), $name, $at));
	}

	/**
	 * Replays the dependencies of the trace's answer into the active frames.
	 */
	private function replayed(LocalAnswer $answer): LocalAnswer
	{
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer;
	}

}
