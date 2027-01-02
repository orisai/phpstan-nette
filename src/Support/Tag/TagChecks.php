<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use OriPhpstan\Trace\Support\PackageTag;
use OriPhpstan\Trace\Support\TagViolation;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;

/**
 * Where an area reads its tags and what it reads in them, as a service tagged `orisai.nette.tagChecks`.
 */
interface TagChecks
{

	/**
	 * Every tag of the area.
	 *
	 * @return list<PackageTag>
	 */
	public function getTags(): array;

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
