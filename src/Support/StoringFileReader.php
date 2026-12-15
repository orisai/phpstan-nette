<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use OriPhpstan\Trace\Support\FirstPartyFileReader;

/**
 * A reader whose work on one file a worker can do ahead: it stores what read() takes from a PHP file, and from a template
 * what a later lookup takes, so the process that forked the worker finds it stored.
 */
interface StoringFileReader extends FirstPartyFileReader
{

	public function store(string $file): void;

}
