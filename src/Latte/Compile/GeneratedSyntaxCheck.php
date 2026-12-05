<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use OriPhpstan\Nette\Latte\Postprocess\LineMapper;
use PhpParser\Error;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use function intdiv;
use function sprintf;

// Latte 2 prints the template's PHP expressions verbatim, and so does Latte 3's {php} (RawPhpExtension):
// a malformed one only fails once PHP loads the compiled class - Latte 3.1's Engine reports that
// ParseError as "Error in template". Left to PHPStan, the unparsable file would suppress every other
// finding of the run.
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

	// Compiled code PHP's newest grammar reads but the analysed version does not: Latte prints a template's expressions
	// as written (PHP 8.5's `|>`), so the template needs a newer PHP. Left to PHPStan, the parse error is a severe one,
	// after which PHPStan prints nothing but the severe errors of the run.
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
