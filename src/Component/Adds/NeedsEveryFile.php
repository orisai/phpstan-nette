<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use RuntimeException;

// A worker asked about a fact whose answer depends on the facts or declarations of other files
// (ComponentAdds::mayGiveReason()), which only the end of the run has.
final class NeedsEveryFile extends RuntimeException
{

}
