<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Exception;

/**
 * Ends a presenter factory's lookup at the class it is about to load.
 */
final class FoundPresenterClass extends Exception
{

}
