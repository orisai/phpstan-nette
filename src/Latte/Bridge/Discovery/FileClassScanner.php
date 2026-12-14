<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use OriPhpstan\Trace\Support\TokenFactsStore;

/**
 * The class-likes a file declares: the first one as the identity of a read-set file, or every one.
 */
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
