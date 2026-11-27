<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Model;

// Public API: models replacing the trace of method bodies. A service implementing it and tagged
// orisai.nette.tracing.bodyModels names, per modelled class, a PHP file declaring one class whose methods are the models:
// where the trace would enter a method of the modelled class (the class declaring it), it runs the model's method of the
// same name instead, on the same object, its arguments bound to the model's parameters, as if it were the body. A
// method of a subclass overriding it keeps its own body unless the model's method carries @trace-model-overrides. The
// file is parsed, never loaded; a model is trusted, and a wrong one gives wrong answers
// (orisai.nette.tracing.traceModelledBodies traces the bodies in full to compare).
interface BodyModels
{

	/**
	 * @return array<string, string> the modelled class => the file of the class holding its models
	 */
	public function modelFiles(): array;

}
