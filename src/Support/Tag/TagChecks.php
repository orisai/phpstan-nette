<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;

/**
 * Where an area reads its tags and what it reads in them, as a service tagged `orisai.nette.tagChecks`.
 */
interface TagChecks
{

	public function isEnabled(): bool;

	/**
	 * @return string the identifier prefix of the area, e.g. `orisai.nette.forms`
	 */
	public function getIdentifierPrefix(): string;

	/**
	 * Every tag of the area.
	 *
	 * @return list<TagPlace>
	 */
	public function getPlaces(): array;

	/**
	 * Why a tag read on classes is not read on this one.
	 *
	 * @param Scope|null $scope null in a stub file
	 * @return string|null null where it is read
	 */
	public function classMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		?Scope $scope
	): ?string;

	/**
	 * Why a tag read on methods is not read on this one.
	 *
	 * @param ClassReflection $class the class the method is analysed in, which uses the trait of a trait method
	 * @return string|null null where it is read
	 */
	public function methodMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method
	): ?string;

	/**
	 * What is wrong with a tag where it is read.
	 *
	 * @param bool $inStub also what a rule of the area reports of analysed code
	 * @return list<TagViolation>
	 */
	public function classViolations(string $tag, string $docComment, ClassReflection $class, bool $inStub): array;

	/**
	 * What is wrong with a tag where it is read.
	 *
	 * @param bool $inStub also what a rule of the area reports of analysed code
	 * @return list<TagViolation>
	 */
	public function methodViolations(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method,
		bool $inStub
	): array;

}
