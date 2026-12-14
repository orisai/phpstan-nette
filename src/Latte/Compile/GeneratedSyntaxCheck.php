<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use OriPhpstan\Nette\Latte\Postprocess\LineMapper;
use PhpParser\Error;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use function intdiv;
use function sprintf;

/** Reports compiled template code PHP cannot parse as a template error instead of a PHPStan parse error. */
final class GeneratedSyntaxCheck
{

	private ?Parser $parser = null;

	public function check(string $phpSource, string $lineMarkerPattern): ?Diagnostic
	{
		$this->parser ??= (new ParserFactory())->createForNewestSupportedVersion();

		try {
			$this->parser->parse($phpSource);
		} catch (Error $e) {
			$map = (new LineMapper($lineMarkerPattern))->buildMap($phpSource);

			return new Diagnostic(
				'orisai.nette.latte.parseError',
				'Error in template: ' . $e->getRawMessage(),
				$map[$e->getStartLine()] ?? 1,
			);
		}

		return null;
	}

	/** Compiled code PHP's newest grammar reads but the analysed PHP version does not (PHP 8.5's `|>`). */
	public static function newerSyntax(
		string $phpSource,
		string $lineMarkerPattern,
		int $analysedMajor,
		int $analysedMinor
	): ?Diagnostic
	{
		$error = self::errorFor($phpSource, $analysedMajor, $analysedMinor);
		if ($error === null) {
			return null;
		}

		$map = (new LineMapper($lineMarkerPattern))->buildMap($phpSource);
		$line = $map[$error->getStartLine()] ?? 1;
		$analysed = $analysedMajor . '.' . $analysedMinor;

		$newest = PhpVersion::getNewestSupported()->id;
		$newestMajor = intdiv($newest, 10_000);
		for ($major = $analysedMajor, $minor = $analysedMinor + 1; $major <= $newestMajor; $major++, $minor = 0) {
			for (; $minor <= ($major === $newestMajor ? intdiv($newest % 10_000, 100) : 4); $minor++) {
				if (self::errorFor($phpSource, $major, $minor) !== null) {
					continue;
				}

				return new Diagnostic(
					'orisai.nette.latte.parseError',
					sprintf('Template needs PHP %d.%d, the analysed PHP version is %s.', $major, $minor, $analysed),
					$line,
					sprintf(
						'Latte writes its PHP expressions into the compiled template as they are, which PHP %s does not parse: %s',
						$analysed,
						$error->getRawMessage(),
					),
				);
			}
		}

		return new Diagnostic(
			'orisai.nette.latte.parseError',
			sprintf('Error in template for PHP %s: %s', $analysed, $error->getRawMessage()),
			$line,
		);
	}

	private static function errorFor(string $phpSource, int $major, int $minor): ?Error
	{
		try {
			(new ParserFactory())->createForVersion(PhpVersion::fromComponents($major, $minor))->parse($phpSource);
		} catch (Error $e) {
			return $e;
		}

		return null;
	}

}
