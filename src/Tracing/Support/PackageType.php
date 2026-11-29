<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

// Whether the analysed code is a project or a library: the root composer.json's `type` (`project`, anything else or
// none a library), unless orisai.nette.packageType names it.
final class PackageType
{

	public const PROJECT = 'project';

	public const LIBRARY = 'library';

	/** @var self::PROJECT|self::LIBRARY */
	private string $type;

	/**
	 * @param self::PROJECT|self::LIBRARY|null $configured
	 */
	public function __construct(?string $configured, ProjectInstalledVersions $installed)
	{
		$this->type = $configured ?? ($installed->getRootType() === self::PROJECT ? self::PROJECT : self::LIBRARY);
	}

	/**
	 * @return self::PROJECT|self::LIBRARY
	 */
	public function get(): string
	{
		return $this->type;
	}

}
