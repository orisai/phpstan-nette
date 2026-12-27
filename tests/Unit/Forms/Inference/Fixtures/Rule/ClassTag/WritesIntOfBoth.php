<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ClassTag;

/**
 * @orisai-nette-form-read-type int
 * @orisai-nette-form-write-type int
 */
class WritesIntOfBoth extends WritesWithin implements WritesNumbersInterface
{

}
