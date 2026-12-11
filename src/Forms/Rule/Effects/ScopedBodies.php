<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule\Effects;

use OriPhpstan\Nette\Support\DeclaredNames;
use OriPhpstan\Trace\Facts\ScopePass;
use OriPhpstan\Trace\Facts\ScopeWalks;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Trait_;

// The scope tier of the body holding a read: the tracing core's whole-body pass (ScopeWalks, ScopePass) of a method of
// a class, of a trait as the class using it (its own tier, ScopeFacts::inContext()) or of a function, run once per
// body, context and process, kept only when no open question but its own cut it. A read typed inside that pass asks
// about its body again and is cut: it answers at the syntax tier, as a trait's method read without the class using it,
// a file's top level and an anonymous class's method do.
final class ScopedBodies
{

	private const QUESTION = "read point scope\0";

	private ScopeWalks $walks;

	private ScopePass $pass;

	private OpenQuestions $questions;

	public function __construct(ScopeWalks $walks, ScopePass $pass, OpenQuestions $questions)
	{
		$this->walks = $walks;
		$this->pass = $pass;
		$this->questions = $questions;
	}

	// Whether the body's scope tier is complete in the context ('' its own, a trait method's the class using it), after a
	// pass run here when it was not.
	public function complete(string $file, VariableEffects $body, ?ClassLike $class, ?string $context = null): bool
	{
		$node = $body->getNode();
		$trait = $class instanceof Trait_;
		$context = $trait ? $context : '';
		$method = $node instanceof ClassMethod
			&& $class !== null
			&& ($trait ? $context !== null && $context !== '' : DeclaredNames::ofClass($class) !== null);
		if (
			$context === null
			|| (
				!$method
				&& !(
					$node instanceof Function_
					&& $class === null
					&& $node->name->toString() !== VariableEffects::STATEMENTS_NAME
				)
			)
		) {
			return false;
		}

		$key = self::QUESTION . $file . "\0" . $node->getStartFilePos() . "\0" . $context;
		if ($this->questions->ask($key)) {
			return false;
		}

		if ($body->scope()->inContext($context) !== null) {
			return true;
		}

		$this->questions->enter($key);
		try {
			$stage = $this->pass->stage(
				$body,
				$this->walks->ofBody($file, $node, $class, $trait ? $context : null),
				$context,
			);
		} finally {
			$this->questions->leave();
		}

		if ($stage === null || !$this->questions->lastStorable($key)) {
			return false;
		}

		$stage->keep();

		return true;
	}

}
