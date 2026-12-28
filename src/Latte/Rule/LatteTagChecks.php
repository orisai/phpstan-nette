<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Bridge\Callers\GenericRenders;
use OriPhpstan\Nette\Support\Tag\TagChecks;
use OriPhpstan\Nette\Support\Tag\TagPlace;
use OriPhpstan\Nette\Support\Tag\TagViolation;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;

/**
 * The tags of the Latte area; what a tag says of a method of analysed code is checked by GenericRenderAnnotationRule.
 */
final class LatteTagChecks implements TagChecks
{

	private bool $enabled;

	private GenericRenders $renders;

	public function __construct(bool $enabled, GenericRenders $renders)
	{
		$this->enabled = $enabled;
		$this->renders = $renders;
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.latte';
	}

	public function getPlaces(): array
	{
		return [new TagPlace(GenericRenders::TAG, TagPlace::OnMethod, 'it is read on a method', true)];
	}

	public function classMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		?Scope $scope
	): ?string
	{
		return null; // @codeCoverageIgnore no tag of the area is read on a class
	}

	public function methodMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method
	): ?string
	{
		return null;
	}

	public function classViolations(string $tag, string $docComment, ClassReflection $class, bool $inStub): array
	{
		return []; // @codeCoverageIgnore no tag of the area is read on a class
	}

	public function methodViolations(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method,
		bool $inStub
	): array
	{
		if (!$inStub) {
			return [];
		}

		$label = $method->getDeclaringClass()->getDisplayName() . '::' . $method->getName() . '()';
		$violations = [];
		foreach ($this->renders->tagsOf($docComment) as $parameter) {
			$message = GenericRenderAnnotationRule::signatureViolation($parameter, $method, $label);
			if ($message !== null) {
				$violations[] = new TagViolation(GenericRenderAnnotationRule::IDENTIFIER, $message);
			}
		}

		return $violations;
	}

}
