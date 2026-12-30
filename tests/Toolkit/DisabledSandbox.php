<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

/** The finding every {sandbox} gets where the installed Latte disables the tag. */
final class DisabledSandbox
{

	public const TIP = 'Latte 2 disables {sandbox} since 2.11.8 as insecure, Latte 3 supports it.';

	/**
	 * @param string $place what precedes the identifier in the findings of the test
	 * @return list<string> empty where the installed Latte renders the tag
	 */
	public static function findingAt(string $place, string $tip = ''): array
	{
		return InstalledVersionsGuard::satisfies('latte/latte', '>=2.11.8 <3.0')
			? [
				$place . ' orisai.nette.latte.disabledSandbox Tag {sandbox} always throws an exception, the installed'
					. ' Latte does not support it.' . $tip,
			]
			: [];
	}

}
