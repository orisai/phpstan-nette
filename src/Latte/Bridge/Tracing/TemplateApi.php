<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine as LatteEngine;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use ReflectionMethod;
use function in_array;
use function strtolower;

// The template and engine methods the Latte domain reads by their effects (TemplateEffects): a call of them is never
// followed. Every other method of these classes is followed like any vendor body, so what setTranslator() registers
// is read off its body. TemplateApiParityTest runs them.
final class TemplateApi
{

	public const CLASSES = [BridgeTemplate::class, DefaultTemplate::class, UiTemplate::class, LatteEngine::class];

	public const METHODS = [
		'__construct',
		'render',
		'rendertostring',
		'__tostring',
		'addfilter',
		'addfilterloader',
		'addfunction',
		'setfile',
		'getfile',
		'setparameters',
		'add',
		'getparameters',
		'getlatte',
		'addextension',
		'addprovider',
		'addmacro',
	];

	public static function models(ReflectionMethod $target): bool
	{
		return in_array($target->getDeclaringClass()->getName(), self::CLASSES, true)
			&& in_array(strtolower($target->getName()), self::METHODS, true);
	}

}
