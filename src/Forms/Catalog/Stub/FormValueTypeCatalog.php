<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

/**
 * The method-keyed value facts of Nette's own control factories; listing a method makes it a vendor value factory.
 */
interface FormValueTypeCatalog
{

	/** @orisai-nette-form-read-type string */
	public function addText(): void;

	/** @orisai-nette-form-read-type string */
	public function addPassword(): void;

	/** @orisai-nette-form-read-type string */
	public function addEmail(): void;

	/** @orisai-nette-form-read-type string */
	public function addTextArea(): void;

	/**
	 * @orisai-nette-form-read-type int|null
	 * @orisai-nette-form-write-spec integer
	 */
	public function addInteger(): void;

	/**
	 * @orisai-nette-form-read-type float|null
	 * @orisai-nette-form-write-spec float
	 */
	public function addFloat(): void;

	/** @orisai-nette-form-read-type string */
	public function addColor(): void;

	/** @orisai-nette-form-read-type bool */
	public function addCheckbox(): void;

	/** @orisai-nette-form-read-type string|null */
	public function addHidden(): void;

	/** @orisai-nette-form-read-type int|string|null */
	public function addSelect(): void;

	/** @orisai-nette-form-read-type int|string|null */
	public function addRadioList(): void;

	/** @orisai-nette-form-read-type list<int|string> */
	public function addMultiSelect(): void;

	/** @orisai-nette-form-read-type list<int|string> */
	public function addCheckboxList(): void;

	/** @orisai-nette-form-read-type Nette\Http\FileUpload */
	public function addUpload(): void;

	/** @orisai-nette-form-read-type list<Nette\Http\FileUpload> */
	public function addMultiUpload(): void;

	/** @orisai-nette-form-read-type DateTimeImmutable|null */
	public function addDate(): void;

	/** @orisai-nette-form-read-type DateTimeImmutable|null */
	public function addTime(): void;

	/** @orisai-nette-form-read-type DateTimeImmutable|null */
	public function addDateTime(): void;

}
