<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Model;

use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

/**
 * @internal
 */
// A changed, added or removed model, or the switch tracing the bodies in full, may change what any file's analysis
// read from a trace: the whole result cache goes.
// @phpstan-ignore class.implementsDeprecatedInterface (a model is read by any trace, so no file names it)
final class BodyModelsMetaExtension implements ResultCacheMetaExtension
{

	private BodyModelRegistry $models;

	public function __construct(BodyModelRegistry $models)
	{
		$this->models = $models;
	}

	public function getKey(): string
	{
		return 'orisai.nette.tracing.bodyModels';
	}

	public function getHash(): string
	{
		return $this->models->digest();
	}

}
