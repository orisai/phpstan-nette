<?php declare(strict_types = 1);

namespace OriPhpstan\Trace\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use function assert;
use function dirname;
use function is_file;
use function ksort;
use function sha1_file;
use function strlen;
use function substr;

final class SourceTreeDigest
{

	private function __construct()
	{
	}

	// The sources of the tracing core, which the salt of a store keeping traced answers covers.
	public static function traceSources(): string
	{
		return dirname(__DIR__);
	}

	/**
	 * @param array<string, string> $roots label => absolute directory or file, which must exist
	 */
	public static function of(array $roots): string
	{
		$parts = [];
		foreach ($roots as $label => $root) {
			if (is_file($root)) {
				$parts[$label] = (string) sha1_file($root);

				continue;
			}

			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
			);

			foreach ($iterator as $info) {
				assert($info instanceof SplFileInfo);
				if (!$info->isFile() || substr($info->getFilename(), -4) !== '.php') {
					continue;
				}

				$parts[$label . '/' . substr($info->getPathname(), strlen($root) + 1)] = (string) sha1_file(
					$info->getPathname(),
				);
			}
		}

		ksort($parts);

		$serialized = '';
		foreach ($parts as $relativePath => $hash) {
			$serialized .= $relativePath . ':' . $hash . '|';
		}

		return $serialized;
	}

}
