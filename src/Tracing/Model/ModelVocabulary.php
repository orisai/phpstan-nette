<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Model;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use function in_array;
use function ltrim;
use function strtolower;

// The functions of functions.php a model may call, recognised by name: the trace runs none of them.
final class ModelVocabulary
{

	public const MAYBE = 'oriphpstan\nette\tracing\model\maybe';

	public const ANY_NAME = 'oriphpstan\nette\tracing\model\anyname';

	public const UNREAD = 'oriphpstan\nette\tracing\model\unread';

	private const WORDS = [self::MAYBE, self::ANY_NAME, self::UNREAD];

	// The word the call says, null for any other call.

	/**
	 * @return self::MAYBE|self::ANY_NAME|self::UNREAD|null
	 */
	public static function of(FuncCall $call): ?string
	{
		if (!$call->name instanceof Name) {
			return null;
		}

		$namespaced = $call->name->getAttribute('namespacedName');
		foreach ([$namespaced instanceof Name ? $namespaced->toString() : null, $call->name->toString()] as $name) {
			$word = $name === null ? null : strtolower(ltrim($name, '\\'));
			if ($word !== null && in_array($word, self::WORDS, true)) {
				return $word;
			}
		}

		return null;
	}

}
