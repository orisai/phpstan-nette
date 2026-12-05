<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use PhpParser\Node\Expr;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;

// What a clone in a method or function copies of the children attached to the object it clones, as the component trace
// of the body answers it before the clone's statement runs; the files the trace read declared to the scope.
final class ClonedChildren
{

	private AttachmentTracer $tracer;

	public function __construct(AttachmentTracer $tracer)
	{
		$this->tracer = $tracer;
	}

	// The classes of the forms containers attached to every object the clone copies, as children or under children, on
	// every path reaching it (added, assigned or created through a factory before it), and the classes of the children
	// between; null where a path may copy none, or inside a closure.

	/**
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	public function formsAt(Expr $clone, Scope $scope): ?array
	{
		$trace = $this->tracer->traceAt($scope);
		if ($trace === null) {
			return null;
		}

		foreach ($trace->getReadFiles() as $file) {
			if (
				$file !== $scope->getFile()
				&& $this->tracer->isFirstParty($file)
				&& $scope instanceof DependencyTracker
			) {
				$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
			}
		}

		return $trace->formsClonedAt($clone);
	}

}
