<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\ResolvingExpressions;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Type;
use function strpos;

/** Types answered(1) by a question, and leaves the call to PHPStan while it is resolving it. */
final class AnsweredCallResolver implements ExpressionTypeResolverExtension
{

	public const QUESTION = 'answered';

	public ResolvingExpressions $resolving;

	private OpenQuestions $questions;

	public function __construct(OpenResolutions $resolutions, OpenQuestions $questions)
	{
		$this->resolving = new ResolvingExpressions(self::class, $resolutions);
		$this->questions = $questions;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$expr instanceof FuncCall
			|| !$expr->name instanceof Name
			|| strpos($expr->name->toString(), 'answered') === false
			|| $this->resolving->has($expr, $scope)
		) {
			return null;
		}

		$this->questions->ask(self::QUESTION);
		$number = $expr->getArgs()[0]->value;

		return $number instanceof Int_ ? new ConstantStringType('answer ' . $number->value) : null;
	}

}
