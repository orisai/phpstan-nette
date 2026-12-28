<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

use Nette\Forms\Container;

/** @orisai-nette-form-replicator 1 */
class CheckedRows extends Container
{
}

/** @orisai-nette-form-replicator first */
class NoPositionRows extends Container
{
}

/** @orisai-nette-form-replicator 1 App\Nope */
class UnknownRows extends Container
{
}

/**
 * @orisai-nette-form-replicator 1
 * @orisai-nette-form-replicator 2
 */
class TwiceRows extends Container
{
}

/** @orisai-nette-form-replicator 1 */
final class PlainRows
{
}

/** @orisai-nette-form-replicator 1 */
interface InterfaceRows
{
}
