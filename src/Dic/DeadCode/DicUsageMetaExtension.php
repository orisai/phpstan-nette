<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\DeadCode;

use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

/**
 * Reads the container usages in the main process, before any file is analysed or handed to a worker; its hash never
 * moves, as what an analysis reads of the usages is tracked per class.
 */
// @phpstan-ignore class.implementsDeprecatedInterface (the only pre-analysis seam, see above)
final class DicUsageMetaExtension implements ResultCacheMetaExtension
{

	private DicUsageProvider $provider;

	public function __construct(DicUsageProvider $provider)
	{
		$this->provider = $provider;
	}

	public function getKey(): string
	{
		return 'orisai.nette.dic.deadCodeUsages';
	}

	public function getHash(): string
	{
		PhpstanRuntimeStubs::ensureLoaded();
		$this->provider->prepare();

		return 'pre-analysis build';
	}

}
