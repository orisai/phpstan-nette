<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

// Not a salt: what the inject answers read is read here, in the main process, before any file is analysed or handed to
// a worker (ResultCacheManager::restore() calls every meta extension once, the only pre-analysis seam). The hash never
// moves; what an analysis reads of the answers is tracked per class (InjectionValueExtension).
// @phpstan-ignore class.implementsDeprecatedInterface (the only pre-analysis seam, see above)
final class InjectionsMetaExtension implements ResultCacheMetaExtension
{

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	public function getKey(): string
	{
		return 'orisai.nette.dic.injections';
	}

	public function getHash(): string
	{
		PhpstanRuntimeStubs::ensureLoaded();
		$this->injections->prepare();

		return 'pre-analysis build';
	}

}
