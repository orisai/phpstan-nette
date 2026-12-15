<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Compile;

use OriPhpstan\Nette\Latte\Compile\GeneratedSyntaxCheck;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class GeneratedSyntaxCheckTest extends BaseTestCase
{

	public function testCodeTheAnalysedVersionParsesNeedsNothing(): void
	{
		self::assertNull(
			GeneratedSyntaxCheck::newerSyntax("<?php\necho 1;\n", ShapeFamily::LINE_MARKER_PATTERN_LINE, 7, 2),
		);
	}

	/** PHP 7.3 does not parse an arrow function either, the first version parsing it is named. */
	public function testCodeOfANewerVersionNamesTheFirstVersionParsingIt(): void
	{
		$diagnostic = GeneratedSyntaxCheck::newerSyntax(
			"<?php\n\$f = fn () => 1; /* line 3 */\n",
			ShapeFamily::LINE_MARKER_PATTERN_LINE,
			7,
			2,
		);

		self::assertNotNull($diagnostic);
		self::assertSame('orisai.nette.latte.parseError', $diagnostic->getIdentifier());
		self::assertSame(3, $diagnostic->getLatteLine());
		self::assertSame('Template needs PHP 7.4, the analysed PHP version is 7.2.', $diagnostic->getMessage());
		self::assertSame(
			'Latte writes its PHP expressions into the compiled template as they are, which PHP 7.2 does not parse: '
			. 'Syntax error, unexpected T_DOUBLE_ARROW',
			$diagnostic->getTip(),
		);
	}

	public function testCodeNoVersionParsesIsAnErrorOfTheAnalysedVersion(): void
	{
		$diagnostic = GeneratedSyntaxCheck::newerSyntax(
			"<?php\necho ; /* line 2 */\n",
			ShapeFamily::LINE_MARKER_PATTERN_LINE,
			8,
			3,
		);

		self::assertNotNull($diagnostic);
		self::assertSame(2, $diagnostic->getLatteLine());
		self::assertSame("Error in template for PHP 8.3: Syntax error, unexpected ';'", $diagnostic->getMessage());
		self::assertNull($diagnostic->getTip());
	}

}
