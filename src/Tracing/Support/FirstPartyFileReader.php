<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

// An area reading every first-party file ahead of the analysis. The pre-analysis pass hands it each file while the
// file's shared parse is at hand, so the file is parsed once for every reader; what the reader takes from it is the
// reader's to keep, under its own keys. Once every file was read, the pass tells it so.
interface FirstPartyFileReader
{

	public function read(string $file): void;

	public function finish(): void;

}
