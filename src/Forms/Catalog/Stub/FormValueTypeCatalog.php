<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

/**
 * The method-keyed value facts of Nette's own control factories; listing a method makes it a vendor value factory.
 */
interface FormValueTypeCatalog
{

	/** @form-read-type string */
	public function addText(): void;

	/** @form-read-type string */
	public function addPassword(): void;

	/** @form-read-type string */
	public function addEmail(): void;

	/** @form-read-type string */
	public function addTextArea(): void;

	/**
	 * @form-read-type int|null
	 * @form-write-spec integer
	 */
	public function addInteger(): void;

	/**
	 * @form-read-type float|null
	 * @form-write-spec float
	 */
	public function addFloat(): void;

	/** @form-read-type string */
	public function addColor(): void;

	/** @form-read-type bool */
	public function addCheckbox(): void;

	/** @form-read-type string|null */
	public function addHidden(): void;

	/** @form-read-type int|string|null */
	public function addSelect(): void;

	/** @form-read-type int|string|null */
	public function addRadioList(): void;

	/** @form-read-type list<int|string> */
	public function addMultiSelect(): void;

	/** @form-read-type list<int|string> */
	public function addCheckboxList(): void;

	/** @form-read-type Nette\Http\FileUpload */
	public function addUpload(): void;

	/** @form-read-type list<Nette\Http\FileUpload> */
	public function addMultiUpload(): void;

	/** @form-read-type DateTimeImmutable|null */
	public function addDate(): void;

	/** @form-read-type DateTimeImmutable|null */
	public function addTime(): void;

	/** @form-read-type DateTimeImmutable|null */
	public function addDateTime(): void;

}
