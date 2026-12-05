<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

// shipmonk/dead-code-detector 1.5 reads every public property of a typed template (its LatteUsageProvider), which hides
// what the library's TemplateUsageProvider and the detector itself report of them; the tests run without it.
return InstalledVersionsGuard::satisfies('shipmonk/dead-code-detector', '>=1.5')
	? ['parameters' => ['shipmonkDeadCode' => ['usageProviders' => ['latte' => ['enabled' => false]]]]]
	: [];
