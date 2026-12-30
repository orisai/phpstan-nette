<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte3;

use Latte\Compiler\Nodes\Php\Expression\CastNode;
use Latte\Compiler\PrintContext;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\EscapingEliminator;

/**
 * A cast the template writes, printed behind a comment telling it from the casts Latte generates around a value.
 */
final class WrittenCastNode extends CastNode
{

	public static function of(CastNode $node): self
	{
		return new self($node->type, $node->expr, $node->position);
	}

	public function print(PrintContext $context): string
	{
		return EscapingEliminator::WRITTEN_CAST_COMMENT . parent::print($context);
	}

}
