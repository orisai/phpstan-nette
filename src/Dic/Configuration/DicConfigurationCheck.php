<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Configuration;

use OriPhpstan\Nette\Configuration\ConfigurationCheck;
use OriPhpstan\Nette\Configuration\InvalidConfiguration;

final class DicConfigurationCheck implements ConfigurationCheck
{

	public function check(array $config): void
	{
		InvalidConfiguration::assertReadableFile('dic.containerLoader', $config['dic']['containerLoader']);
	}

}
