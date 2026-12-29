<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;

/**
 * The classes a template acts for and the components it names.
 */
interface TemplateActors
{

	/** The variable of a template naming its renderer. */
	public const RENDERER = 'control';

	public function isTemplate(Scope $scope): bool;

	/**
	 * The classes whose component a template renders, itself or through a template including it.
	 *
	 * @return list<ClassReflection>
	 */
	public function renderersOf(Scope $scope): array;

	/**
	 * The classes the variable of a template naming its presenter may be of.
	 *
	 * @return list<ClassReflection>|null null for any other variable
	 */
	public function presentersOf(Variable $variable, Scope $scope): ?array;

	/**
	 * The name of the child of the renderer a compiled tag such as `{control order}` or `{form order}` reads.
	 */
	public function nameOfTag(StaticCall $call): ?Expr;

}
