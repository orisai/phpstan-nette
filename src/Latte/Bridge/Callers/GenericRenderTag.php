<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\MethodReflection;
use function array_search;
use function assert;
use function is_int;
use function stripos;

/**
 * `@orisai-nette-latte-generic-render $parameter`: the method renders the template in the parameter as its callers pass
 * it; an override renders at least the same parameters so.
 */
final class GenericRenderTag implements MethodTag
{

	private GenericRenders $renders;

	public function __construct(GenericRenders $renders)
	{
		$this->renders = $renders;
	}

	public function getName(): string
	{
		return GenericRenders::TAG;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.latte';
	}

	public function getParts(): array
	{
		return [new TagPart('the parameters whose template it renders as its callers pass it', TagPart::Input)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return stripos($docComment, GenericRenders::TAG) !== false;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		$parameters = [];
		foreach ($writtenOn->getVariants()[0]->getParameters() as $parameter) {
			$parameters[] = $parameter->getName();
		}

		$rendered = [];
		foreach ($this->renders->tagsOf($docComment) as $name) {
			$position = $name === null ? false : array_search($name, $parameters, true);
			if (is_int($position)) {
				$rendered[$position] = $name;
			}
		}

		return $rendered === [] ? null : new GenericRenderValue($rendered);
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		assert($override instanceof GenericRenderValue && $overridden instanceof GenericRenderValue);
		$own = $override->getParameters();
		foreach ($overridden->getParameters() as $position => $name) {
			if (!isset($own[$position])) {
				return 'it must also render parameter #' . ($position + 1) . ' $' . $name . ' as its callers pass it';
			}
		}

		return null;
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		return null; // an overridden method without the tag renders none of its parameters as passed
	}

}
