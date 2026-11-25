<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Exception;

// The syntax cannot tell whether a body shows component evidence (ComponentAddExtractor::evidenceOf()).
final class CannotTell extends Exception
{

}
