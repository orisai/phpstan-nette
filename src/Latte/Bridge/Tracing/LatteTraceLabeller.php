<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine;
use Nette\Application\UI\Template;
use OriPhpstan\Trace\Debug\TraceLabeller;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionMethod;
use function basename;
use function implode;
use function strtolower;

/**
 * What a call does to a template object or an engine in the Latte domain's words, for dumpTrace().
 */
final class LatteTraceLabeller implements TraceLabeller
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	public function label(CallLike $call, ?ReflectionMethod $target): ?string
	{
		if ($target === null || $call->isPartialFunctionApplication()) {
			return null;
		}

		$declaring = $target->getDeclaringClass()->getName();
		if (!$this->reflectionProvider->hasClass($declaring)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($declaring);
		if (!$class->is(Template::class) && !$class->is(Engine::class)) {
			return null;
		}

		$args = $call->getArgs();
		$first = ($args[0] ?? null) instanceof Arg ? $args[0]->value : null;
		switch (strtolower($target->getName())) {
			case 'setfile':
				$file = $first === null ? null : self::file($first);

				return $file === null ? 'sets a file that is not a literal' : "sets file '" . $file . "'";
			case 'addfilter':
			case 'addfunction':
				$kind = strtolower($target->getName()) === 'addfilter' ? 'filter' : 'function';

				return $first instanceof String_
					? 'registers ' . $kind . " '" . $first->value . "'"
					: 'registers a ' . $kind . ' under a name that is not a literal';
			case 'render':
			case 'rendertostring':
				return self::render($args);
			default:
				return null;
		}
	}

	/**
	 * @param array<Arg> $args
	 */
	private static function render(array $args): string
	{
		$file = ($args[0] ?? null) instanceof Arg ? $args[0]->value : null;
		$label = $file === null
			? 'renders its file'
			: (self::file($file) === null ? 'renders a file that is not a literal' : "renders '" . self::file(
				$file,
			) . "'");
		$parameters = ($args[1] ?? null) instanceof Arg ? $args[1]->value : null;
		if (!$parameters instanceof Array_) {
			return $parameters === null ? $label : $label . ' with parameters that are not a literal';
		}

		$names = [];
		foreach ($parameters->items as $item) {
			if ($item->key instanceof String_) {
				$names[] = '$' . $item->key->value;
			}
		}

		return $names === [] ? $label : $label . ' with ' . implode(', ', $names);
	}

	/** The file's name, of a literal or of a literal appended to a directory. */
	private static function file(Expr $file): ?string
	{
		if ($file instanceof String_) {
			return basename($file->value);
		}

		return $file instanceof Concat && $file->right instanceof String_ ? basename($file->right->value) : null;
	}

}
