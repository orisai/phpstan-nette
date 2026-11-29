<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Includes;

use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

/**
 * @internal
 */
// A changed, added or removed resolver may change what any trace exposes at an include: the whole result cache goes.
// @phpstan-ignore class.implementsDeprecatedInterface (an include site is read by any trace, so no file names it)
final class IncludeResolversMetaExtension implements ResultCacheMetaExtension
{

	private IncludeResolvers $resolvers;

	public function __construct(IncludeResolvers $resolvers)
	{
		$this->resolvers = $resolvers;
	}

	public function getKey(): string
	{
		return 'orisai.nette.tracing.includeResolvers';
	}

	public function getHash(): string
	{
		return $this->resolvers->digest();
	}

}
