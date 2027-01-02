<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;
use RuntimeException;

class DestinationsPresenter extends Presenter
{

	use DestinationsTrait;

	private const OWN = 'Missing:own';

	private string $target = 'Missing:show';

	/**
	 * @param 'Missing:show'|'Target:list' $typed
	 * @param 'Missing:show'|class-string $name
	 */
	public function links(bool $flag, int $number, string $text, string $typed, string $name): void
	{
		$this->link($this->returned($flag));
		$this->link(Destinations::MISSING);
		$this->link($flag ? Destinations::MISSING : Destinations::LISTING);
		$this->link($typed);
		$this->link($flag ? $this->missing() : Destinations::LISTING);
		$this->link($this->nested($flag));
		$this->link(self::made($flag));
		$this->link($this->local($flag));
		$this->link($this->joined());
		$this->link($this->fallback(null));
		$this->link($this->ofTrait());
		$this->link((new DestinationSource())->missing());
		$this->link($this->partly($flag, $text));
		$this->link($flag ? Destinations::MISSING : $text);
		$this->link($this->open());
		$this->link($this->recursive($flag));
		$this->link($this->given('Missing:show'));
		$this->link($this->typedParameter('Missing:show'));
		$this->link($this->changed('Missing:show'));
		$this->link($this->property());
		$this->link($this->many($number));
		$this->link($name);

		$local = $this->returned($flag);
		if ($flag) {
			$local = Destinations::MISSING;
		}

		$this->link($local);
		$local .= $text;
		$this->link($local);
		(function () use ($local): void {
			$inner = $this->missing();
			$this->link($inner);
			$this->link($local);
		})();
		$this->redirect($this->returned($flag), ['id' => 1]);
	}

	private function returned(bool $flag): string
	{
		return $flag ? Destinations::SHOW : Destinations::LISTING;
	}

	private function missing(): string
	{
		return Destinations::MISSING;
	}

	private function nested(bool $flag): ?string
	{
		if ($flag) {
			return null;
		}

		return $this->missing();
	}

	private static function made(bool $flag): string
	{
		if ($flag) {
			throw new RuntimeException();
		}

		return 'Missing:made';
	}

	private function local(bool $flag): string
	{
		$target = $this->missing();
		if ($flag) {
			$target = 'Target:list';
		}

		strlen($target);

		return $target;
	}

	private function joined(): string
	{
		return ($this->nothing() ?: 'Missing') . ':' . 'joined';
	}

	private function nothing(): string
	{
		return '';
	}

	private function fallback(?string $target): string
	{
		return $this->nested(true) ?? 'Target:list';
	}

	private function partly(bool $flag, string $text): string
	{
		return $flag ? Destinations::MISSING : $text;
	}

	public function open(): string
	{
		return Destinations::MISSING;
	}

	private function recursive(bool $flag): string
	{
		return $flag ? $this->recursive(false) : Destinations::MISSING;
	}

	private function given(string $target): string
	{
		return $target;
	}

	/**
	 * @param 'Missing:show'|'Target:list' $target
	 */
	private function typedParameter(string $target): string
	{
		return $target;
	}

	/**
	 * @param 'Missing:show'|'Target:list' $target
	 */
	private function changed(string $target): string
	{
		$target .= $this->target;

		return $target;
	}

	private function property(): string
	{
		return $this->target;
	}

	private function many(int $number): string
	{
		if ($number === 0) {
			return 'Missing:a0';
		}

		if ($number === 1) {
			return 'Missing:a1';
		}

		if ($number === 2) {
			return 'Missing:a2';
		}

		if ($number === 3) {
			return 'Missing:a3';
		}

		if ($number === 4) {
			return 'Missing:a4';
		}

		if ($number === 5) {
			return 'Missing:a5';
		}

		if ($number === 6) {
			return 'Missing:a6';
		}

		if ($number === 7) {
			return 'Missing:a7';
		}

		if ($number === 8) {
			return 'Missing:a8';
		}

		if ($number === 9) {
			return 'Missing:a9';
		}

		if ($number === 10) {
			return 'Missing:a10';
		}

		if ($number === 11) {
			return 'Missing:a11';
		}

		if ($number === 12) {
			return 'Missing:a12';
		}

		if ($number === 13) {
			return 'Missing:a13';
		}

		if ($number === 14) {
			return 'Missing:a14';
		}

		if ($number === 15) {
			return 'Missing:a15';
		}

		if ($number === 16) {
			return 'Missing:a16';
		}

		if ($number === 17) {
			return 'Missing:a17';
		}

		if ($number === 18) {
			return 'Missing:a18';
		}

		if ($number === 19) {
			return 'Missing:a19';
		}

		if ($number === 20) {
			return 'Missing:a20';
		}

		if ($number === 21) {
			return 'Missing:a21';
		}

		if ($number === 22) {
			return 'Missing:a22';
		}

		if ($number === 23) {
			return 'Missing:a23';
		}

		if ($number === 24) {
			return 'Missing:a24';
		}

		if ($number === 25) {
			return 'Missing:a25';
		}

		if ($number === 26) {
			return 'Missing:a26';
		}

		if ($number === 27) {
			return 'Missing:a27';
		}

		if ($number === 28) {
			return 'Missing:a28';
		}

		if ($number === 29) {
			return 'Missing:a29';
		}

		if ($number === 30) {
			return 'Missing:a30';
		}

		if ($number === 31) {
			return 'Missing:a31';
		}

		return Destinations::MISSING;
	}

}
