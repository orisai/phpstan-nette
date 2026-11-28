<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Doubles\Forms\Entity\MemberInfo;
use Tests\OriPhpstan\Nette\Doubles\Forms\Entity\FilterChoices;
use Nette\Forms\Container;
use function Tests\OriPhpstan\Nette\Doubles\Forms\t;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

final class Integration
{

	/** @var array<int, string> */
	private array $contractToItems = [
		91 => '3 měsíce',
		182 => '6 měsíců',
		273 => '9 měsíců',
		365 => '12 měsíců',
		456 => '15 měsíců',
		547 => '18 měsíců',
		638 => '21 měsíců',
		730 => '24 měsíců',
	];

	private string $lang = 'cs';

	public function integration(): void
	{
		$form = new AppForm();

		$form->getElementPrototype()->class('profile-form form-horizontal');

		$mainContainer = $form->addContainer('filter');
		$mainContainer->addHidden('id');

		$ageContainer = $mainContainer->addContainer('age');
		$ageContainer->addText('from', t('Věk'))
			->addCondition($form::FILLED)
			->addRule($form::INTEGER, t('Věk musí být číselná hodnota'))
			->addRule($form::MIN, t('Minimální věk musí být %s let'), 15);
		$ageContainer->addText('to')
			->addCondition($form::FILLED)
			->addRule($form::INTEGER, t('Věk musí být číselná hodnota'))
			->addRule($form::MAX, t('Maximální věk musí být do %s let'), 90);

		$ageContainer['from']->addConditionOn($ageContainer['to'], $form::FILLED)
			->addConditionOn($ageContainer['from'], $form::FILLED)
			->addRule(
				$form::MAX,
				t('Věk v prvním sloupci musí být menší, než ve sloupci druhém'),
				$ageContainer['to'],
			);

		$mainContainer->addRadioList(
			'only_certified',
			t('Certifikovaný shopper'),
			[2 => t('ano'), 1 => t('ne')],
		);

		$mainContainer->addSelect(
			'education_level',
			t('Minimální ukončené vzdělání'),
			$this->pairs(),
		)
			->setPrompt(t('-- vyberte --'));

		$mainContainer->addRadioList(
			'sex',
			t('Pohlaví'),
			[1 => t('muž'), 2 => t('žena')],
		);

		$mainContainer->addRadioList(
			'business_license',
			t('Živnostenský list'),
			[2 => t('ano'), 1 => t('ne')],
		);

		$mainContainer->addSelect(
			'employment_type',
			t('Typ spolupráce'),
			FilterChoices::getEmploymentTypes(),
		)
			->setPrompt(t('-- vyberte --'));

		$mainContainer->addCheckboxList(
			'exclude_groups',
			t('Vyloučit uživatele'),
			$this->pairs(),
		);

		$markContainer = $mainContainer->addContainer('mark');
		$markContainer->addText('from', t('Známka'))
			->addCondition($form::FILLED)
			->addRule($form::FLOAT, t('Známka musí být číselná hodnota'))
			->addRule($form::MIN, t('Minimální známka musí být %s'), 1);
		$markContainer->addText('to')
			->addCondition($form::FILLED)
			->addRule($form::FLOAT, t('Známka musí být číselná hodnota'))
			->addRule($form::MAX, t('Maximální známka musí být do %s'), 5);

		$markContainer['from']->addConditionOn($markContainer['to'], $form::FILLED)
			->addConditionOn($markContainer['from'], $form::FILLED)
			->addRule(
				$form::MAX,
				t('Známka v prvním sloupci musí být menší, než ve sloupci druhém'),
				$markContainer['to'],
			);

		$mainContainer->addSelect('last_login', t('Poslední aktivita'), [
			183 => t('méně než 6 měsíců'),
			365 => t('méně než 1 rok'),
		])->setPrompt(t('-- vyberte --'));

		$operatorCount = 0;
		$voicePlanList = $this->pairs();
		$voicePlan = $mainContainer->addDynamic(
			'voice_plan',
			function (FormContainer $container) use ($form, &$operatorCount, $voicePlanList): void {
				$container->addHidden('id');
				$container->addSelect('operator', t('Operátor'), $voicePlanList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addRadioList(
					'type',
					t('Typ'),
					[0 => t('paušál'), 1 => t('kredit')],
				)
					->setHtmlAttribute('class', 'product-type')
					->addCondition($form::EQUAL, 0)
					->toggle('tariff-' . $operatorCount)
					->toggle('indefinite-' . $operatorCount);
				$container->addRadioList(
					'business_type',
					t('Služební/firemní tarif'),
					[1 => 'Ano', 0 => 'Ne'],
				)
					->addCondition($form::EQUAL, 1)
					->toggle('manage-service-' . $operatorCount);
				$this->addContractDateSelect($container, 'contract', $this->contractToItems);
				$container->addRadioList(
					'indefinite',
					t('Smlouva na dobu neurčitou'),
					[1 => 'Ano', 0 => 'Ne'],
				)
					->setOption('id', 'indefinite-' . $operatorCount);
				$container->addRadioList(
					'manage_service',
					t('Administrátor služby'),
					[1 => 'Ano', 0 => 'Ne'],
				)
					->setOption('id', 'manage-service-' . $operatorCount);

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
				$operatorCount++;
			},
			0,
		);

		$voicePlan->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$fixedLineContainer = $mainContainer->addContainer('fixed_line');
		$fixedLineList = $this->pairs();
		$fixedLine = $fixedLineContainer->addDynamic(
			'brands',
			function (FormContainer $container) use ($fixedLineList): void {
				$container->addHidden('id');
				$container->addSelect('operator', t('Poskytovatel'), $fixedLineList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$fixedLine->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$mobileDeviceContainer = $mainContainer->addContainer('mobile_device');
		$mobileDeviceContainer->addRadioList(
			'use_touchscreen',
			t('Má dotykový telefon'),
			[1 => t('Ano'), 0 => t('Ne')],
		)
			->addCondition($form::EQUAL, 1)
			->toggle('mobile_device_container');

		$mobileDeviceContainer->addSelect(
			'brand_id',
			t('Výrobce'),
			$this->pairs(),
		)
			->setPrompt(t('-- vyberte --'));

		$mainContainer->addRadioList(
			'recording',
			t('Může nahrávat'),
			[1 => t('Ano'), 0 => t('Ne')],
		);

		$drivingPermit = $mainContainer->addContainer('driving_permit');
		$drivingPermit->addRadioList(
			'use_drivingPermit',
			t('Má řidičský průkaz'),
			[1 => t('Ano'), 0 => t('Ne')],
		)
			->addCondition($form::EQUAL, 1)
			->toggle('driving_permit_container');

		$drivingPermit->addHidden('id');
		$drivingPermit->addCheckboxList('drivingPermit', null, $this->pairs());

		$carContainer = $mainContainer->addContainer('car');
		$this->addDateSelect($carContainer, 'from', false, 50);
		$this->addDateSelect($carContainer, 'to', false, 50, 1);

		$carContainer['from']['year']->addConditionOn($carContainer['to']['year'], $form::FILLED)
			->addRule(
				$form::MAX,
				t(
					'První hodnota roku výroby auta nesmí být větší, než hodnota druhá',
				),
				$carContainer['to']['year'],
			);

		$carsList = $this->pairs();
		$cars = $carContainer->addDynamic('brands', function (FormContainer $container) use ($carsList): void {
			$container->addHidden('id');
			$container->addSelect('brand', t('Výrobce'), $carsList)
				->setPrompt(t('-- vyberte --'));
			$container->addCheckbox('opposite', t('nemá'));

			$container->addSubmit('removeNode')
				->setValidationScope([])
				->addRemoveOnClick(function (): void {
				});
		}, 0);

		$cars->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$mopedContainer = $mainContainer->addContainer('moped');
		$this->addDateSelect($mopedContainer, 'from', false, 50);
		$this->addDateSelect($mopedContainer, 'to', false, 50, 1);

		$mopedContainer['from']['year']->addConditionOn($mopedContainer['to']['year'], $form::FILLED)
			->addRule(
				$form::MAX,
				t(
					'První hodnota roku výroby motocyklu nesmí být větší, než hodnota druhá',
				),
				$mopedContainer['to']['year'],
			);

		$mopedList = $this->pairs();
		$moped = $mopedContainer->addDynamic(
			'brands',
			function (FormContainer $container) use ($mopedList): void {
				$container->addHidden('id');
				$container->addSelect('brand', t('Výrobce'), $mopedList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$moped->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$disableEmployersList = $this->pairs();
		$disableEmployers = $mainContainer->addDynamic(
			'disable_employers',
			function (FormContainer $container) use ($disableEmployersList): void {
				$container->addHidden('id');
				$container->addSelect(
					'employer',
					t('Zakázaný zaměstnavatel'),
					$disableEmployersList,
				)
					->setPrompt(t('-- vyberte --'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$disableEmployers->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$disableEmployersTypeList = $this->pairs();
		$disableEmployersType = $mainContainer->addDynamic(
			'disable_employers_type',
			function (FormContainer $container) use ($disableEmployersTypeList): void {
				$container->addHidden('id');
				$container->addSelect(
					'employer_type',
					t('Zakázaný typ zaměstnavatele'),
					$disableEmployersTypeList,
				)
					->setPrompt(t('-- vyberte --'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$disableEmployersType->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$languageList = $this->pairs();
		$language = $mainContainer->addDynamic('language', function (FormContainer $container) use ($languageList): void {
			$container->addHidden('id');
			$container->addSelect('language', t('Jazyk'), $languageList)
				->setPrompt(t('-- vyberte --'));

			$container->addSubmit('removeNode')
				->setValidationScope([])
				->addRemoveOnClick(function (): void {
				});
		}, 0);

		$language->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$inventoryContainer = $mainContainer->addContainer('inventory');
		$inventoryContainer->addCheckboxList(
			'product_type',
			t('Využívá tyto produkty'),
			$this->pairs(),
		)
			->setHtmlAttribute('class', 'product-type');

		$inventoryList = $this->pairs();
		$inventory = $inventoryContainer->addDynamic(
			'brands',
			function (FormContainer $container) use ($inventoryList): void {
				$container->addHidden('id');
				$container->addSelect('name', t('Pojišťovna'), $inventoryList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$inventory->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$buildingCoverContainer = $mainContainer->addContainer('building_cover');
		$buildingCoverContainer->addCheckboxList(
			'product_type',
			t('Využívá tyto produkty'),
			$this->pairs(),
		)
			->setHtmlAttribute('class', 'product-type');

		$buildingCoverList = $this->pairs();
		$buildingCover = $buildingCoverContainer->addDynamic(
			'brands',
			function (FormContainer $container) use ($buildingCoverList): void {
				$container->addHidden('id');
				$container->addSelect('name', t('Spořitelna'), $buildingCoverList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$buildingCover->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$bankContainer = $mainContainer->addContainer('bank');
		$bankContainer->addCheckboxList(
			'product_type',
			t('Využívá tyto produkty'),
			$this->pairs(),
		)
			->setHtmlAttribute('class', 'product-type bank-product-type');

		$bankList = $this->pairs();
		$bank = $bankContainer->addDynamic('brands', function (FormContainer $container) use ($bankList): void {
			$container->addHidden('id');
			$container->addSelect('name', t('Banka'), $bankList)
				->setPrompt(t('-- vyberte --'));
			$container->addCheckbox('opposite', t('nemá'));

			$container->addSubmit('removeNode')
				->setValidationScope([])
				->addRemoveOnClick(function (): void {
				});
		}, 0);

		$bank->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$electricPlanContainer = $mainContainer->addContainer('electric_plan');
		$electricPlanList = $this->pairs();
		$electricPlan = $electricPlanContainer->addDynamic(
			'brands',
			function (FormContainer $container) use ($electricPlanList): void {
				$container->addHidden('id');
				$container->addSelect('operator', t('Dodavatel'), $electricPlanList)
					->setPrompt(t('-- vyberte --'));
				$container->addCheckbox('opposite', t('nemá'));

				$container->addSubmit('removeNode')
					->setValidationScope([])
					->addRemoveOnClick(function (): void {
					});
			},
			0,
		);

		$electricPlan->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$gasContainer = $mainContainer->addContainer('gas');
		$gasList = $this->pairs();
		$gas = $gasContainer->addDynamic('brands', function (FormContainer $container) use ($gasList): void {
			$container->addHidden('id');
			$container->addSelect('operator', t('Dodavatel'), $gasList)
				->setPrompt(t('-- vyberte --'));
			$container->addCheckbox('opposite', t('nemá'));

			$container->addSubmit('removeNode')
				->setValidationScope([])
				->addRemoveOnClick(function (): void {
				});
		}, 0);

		$gas->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		$clientList = $this->pairs();
		$client = $mainContainer->addDynamic('client', function (FormContainer $container) use ($clientList): void {
			$container->addHidden('id');
			$container->addSelect('client', t('Klient'), $clientList)
				->setPrompt(t('-- vyberte --'));
			$container->addCheckbox('opposite', t('má'));

			$container->addSubmit('removeNode')
				->setValidationScope([])
				->addRemoveOnClick(function (): void {
				});
		}, 0);

		$client->addSubmit('addNode')
			->setValidationScope([])
			->addCreateOnClick(false, function (): void {
			});

		if ($this->lang === 'scratch') {
			$scratchContainer = $mainContainer->addContainer('scratch');
			$scratchContainer->addSelect(
				'available',
				t('Počet dostupných poukázek:'),
				['0', '1 - 5', '5 - 10', '10 a více', '1 a více'],
			)
				->setPrompt(t('-- vyberte --'));

			$scratchContainer->addSelect(
				'used',
				t('Počet již použitých poukázek:'),
				['0', '1 - 5', '5 - 10', '10 a více', '1 a více'],
			)
				->setPrompt(t('-- vyberte --'));
		}

		$snacksContainer = $mainContainer->addContainer('snacks');
		$snacksContainer->addRadioList(
			'products_classic',
			t('Je pravidelným kuřákem klasických cigaret?'),
			[1 => t('Ano'), 0 => t('Ne')],
		);
		$snacksContainer->addRadioList(
			'products_electronic',
			t('Je pravidelným kuřákem elektronických cigaret?'),
			[1 => t('Ano'), 0 => t('Ne')],
		)
			->addCondition($form::EQUAL, 1)
			->toggle('snacks_electronic_type_container');
		$snacksContainer->addCheckboxList(
			'products_electronic_type',
			null,
			MemberInfo::getSnackProductsElectricTypeEnum(),
		)
			->addConditionOn($snacksContainer['products_electronic'], $form::EQUAL, 1)
			->setRequired(t('Vyberte prosím druh elektronické cigarety.'));
		$snacksContainer->addRadioList(
			'products_others',
			t('Je pravidelným kuřákem na jiné bázi?'),
			[1 => t('Ano'), 0 => t('Ne')],
		);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  filter: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			    age: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      from: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			      to: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			    },
			    bank: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        name: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			      product_type: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			    },
			    building_cover: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        name: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			      product_type: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			    },
			    business_license: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 1|2|null>,
			    car: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        brand: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			      from: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        month?: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        year: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      },
			      to: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        month?: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        year: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      },
			    },
			    client: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      client: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			      removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			      addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    },
			    disable_employers: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      employer: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			      addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    },
			    disable_employers_type: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      employer_type: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			      addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    },
			    driving_permit: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      drivingPermit: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      use_drivingPermit: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			    },
			    education_level: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			    electric_plan: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        operator: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			    },
			    employment_type: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			    exclude_groups: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			    fixed_line: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        operator: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			    },
			    gas: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        operator: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			    },
			    id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			    inventory: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        name: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			      product_type: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			    },
			    language: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      language: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			      addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    },
			    last_login: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, 183|365|null>,
			    mark: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      from: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			      to: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			    },
			    mobile_device: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brand_id: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      use_touchscreen: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			    },
			    moped: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      brands: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        brand: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			        opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			        removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			        addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      },
			      from: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        month?: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        year: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      },
			      to: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        month?: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        year: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      },
			    },
			    only_certified: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 1|2|null>,
			    recording: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			    scratch?: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      available: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, 0|1|2|3|4|null>,
			      used: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, 0|1|2|3|4|null>,
			    },
			    sex: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 1|2|null>,
			    snacks: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      products_classic: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			      products_electronic: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			      products_electronic_type: Nette\Forms\Controls\CheckboxList<bool|float|int|iterable<BackedEnum|bool|float|int|string|Stringable>|string|null, list<int|string>>,
			      products_others: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			    },
			    voice_plan: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			      business_type: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			      contract: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
			        from: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			        to: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      },
			      id: Nette\Forms\Controls\HiddenField<BackedEnum|bool|float|int|string|Stringable|null, string|null>,
			      indefinite: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			      manage_service: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			      operator: Nette\Forms\Controls\SelectBox<BackedEnum|int|string|null, int|string|null>,
			      opposite: Nette\Forms\Controls\Checkbox<bool|float|int|string|null, bool>,
			      removeNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			      type: Nette\Forms\Controls\RadioList<BackedEnum|int|string|null, 0|1|null>,
			    }>>+ownTests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer{
			      addNode: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
			    },
			  },
			}
			OUTPUT);
	}

	/**
	 * @return array<int, string>
	 */
	private function pairs(): array
	{
		return [];
	}

	/**
	 * @param string $name
	 * @param bool $showMonth
	 * @param int $year
	 * @param int $toFuture
	 * @param bool $reverse
	 * @param int $minYear
	 */
	private function addDateSelect(
		Container $container,
		$name,
		$showMonth = true,
		$year = 5,
		$toFuture = 0,
		$reverse = false,
		$minYear = null
	): Container
	{
		$newContainer = $container->addContainer($name);
		if ($showMonth) {
			$newContainer->addSelect('month', t('Měsíc'), $this->pairs())
				->setPrompt(t('-- vyberte --'));
		}

		$newContainer->addSelect(
			'year',
			t('Rok'),
			$this->pairs(),
		)
			->setPrompt(t('-- vyberte --'));

		return $newContainer;
	}

	/**
	 * @param array<int, string> $items
	 */
	private function addContractDateSelect(Container $container, string $name, array $items): Container
	{
		$newContainer = $container->addContainer($name);
		$newContainer->addSelect('from', null, $items)
			->setPrompt(t('-- vyberte --'));
		$newContainer->addSelect('to', null, $items)
			->setPrompt(t('-- vyberte --'));

		return $newContainer;
	}

}
