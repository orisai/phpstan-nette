<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

// What an outside party knows of an include site: the files it may run and the locals of the including scope they may
// reach (docs/internals/tracing.md#includes). A service tagged orisai.nette.tracing.includeResolver; the first one
// answering a site decides, none answering is the unknown answer.
interface IncludeResolver
{

	public function resolve(IncludeSite $site): ?IncludeAnswer;

	// What the answers depend on besides the files they name (the resolver's code and configuration), constant for a
	// run: it salts every store and the result cache.
	public function fingerprint(): string;

}
