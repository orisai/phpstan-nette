<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;

// Two questions off one scan. A read-set file is one class-like per file (the walk collects them
// from reflection getFileName()), so the FIRST declaration is taken as that file's identity; the
// pre-analysis universe instead needs EVERY declaration, because a class moved into a file that
// already declares one is still a class this configuration analyses (ClassLikeDeclarations).
final class FileClassScanner
{

	private TokenFactsStore $facts;

	public function __construct(?TokenFactsStore $facts = null)
	{
		$this->facts = $facts ?? new TokenFactsStore();
	}

	public function firstClassLikeIn(string $file): ?string
	{
		return $this->declarationsIn($file)[0][0] ?? null;
	}

	/**
	 * @return list<array{string, bool}>
	 */
	public function declarationsIn(string $file): array
	{
		return $this->facts->declarationsIn($file);
	}

}
