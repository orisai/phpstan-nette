<?php declare(strict_types = 1);

// phpcs:ignoreFile

return array (
  'Unit/Forms/Component/Fixtures/DumpType/ClassFactoryServiceOneHop.php:40:builder:createComponentInner' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ContainerRefDynamicReassignMirror.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'monitored_areas/areas:type:Container/happens->CustomReplicatorContainer/happens ; monitored_areas/areas[own]/class:Container->CustomReplicatorContainer ; monitored_areas/areas[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CrossControlNestedFormFieldResolves.php:41:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:23:builder:createComponentB' => 
  array (
    0 => 'old wrong: the builder hands its container `y` to fill(), which reads `p`, a name `y` never holds: the read throws on every path, so creating the component always fails and the trace has no form, where the old engine gives the shape as if the builder returned',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:43:builder:createComponentLater' => 
  array (
    0 => 'both open, for another reason: a callback proven to run later is a maybe arm of the trace, which the builder\'s closed shape leaves out: the read takes the indexed shape with the name possibly there (ShapePrecision::withPossiblyAdded(), G-1)',
    1 => 'name-new-only:viaLater',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MDestructureListReadOnlyStaysClosed.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: a form stored in an array literal is out of sight, also where it is only read',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventCallbackFormParamResolves.php:31:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventFormReceiverClosureResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventLocalVarFormReceiverResolves.php:35:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:116:builder:createComponentFromProperty' => 
  array (
    0 => 'old wrong: a handler read off a property may add a component later: the trace opens the form, the old engine closes it and claims the name absent',
    1 => 'open-new:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:44:builder:createComponentExtCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:33:builder:createComponentAliasingCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormSetDefaultsReadBackAsWritten.php:18:builder:createComponentDefaults' => 
  array (
    0 => 'traced less precise: a written value that is no literal is typed as anything a text control accepts (no scope)',
    1 => 'label:value:string->bool|float|int|string|Stringable',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormValidationScopeReplicator.php:17:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:42:handler#0:joined' => 
  array (
    0 => 'old wrong: a method handed different forms by its calls on $this may miss a name one of them lacks; the old engine claims every name of every call',
    1 => 'x:presence:happens->maybe ; y:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:47:handler#0:exposed' => 
  array (
    0 => 'old wrong: a method that is not private may be called by other classes with forms the trace does not read; the old engine closes the form its class\'s calls hand it',
    1 => 'open-new:unresolved_origin',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInheritedHelperReplicatorResolves.php:18:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: the replicator\'s own children are open where the trace hands the container to code it does not read',
    1 => 'question_filter:type:Container/happens->CustomReplicatorContainer/happens ; question_filter[own]/class:Container->CustomReplicatorContainer ; question_filter[own]/open-new:unfollowed_call ; question_filter[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:40:builder:createComponentWritten' => 
  array (
    0 => 'traced does not know: a local a function writes through a by-reference argument (settype()) has no literal name for the trace; the old engine reads the scope',
    1 => 'open-new:dynamic_name ; name-old-only:typed',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MNestedCreateComponentResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:20:builder:createComponentForm' => 
  array (
    0 => 'old wrong: setRequired() inside a condition requires nothing unconditionally (FormValuesParityTest::testTheModifiersTheFormsDomainModels)',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:35:builder:createComponentMutated' => 
  array (
    0 => 'both open, for another reason: a child the trace holds where the old engine closes the container: their join, opened',
    1 => 'open-old:container_reference ; box/name-new-only:late',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPropertyFetchReturnResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTraitFactoryAsAlias.php:35:handler#0:process' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:114:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: the form may be an object the trace does not know (a foreach value): its fields are possibly present and a call on it opens the form',
    1 => 'open-old:rebind_unproven ; open-new:unfollowed_call ; open-new:unresolved_origin ; name-old-only:local ; name-old-only:loop ; name-new-only:a',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:52:builder:createComponentRemovingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee removing the control: certainly absent, where the old engine keeps it possibly present; a name the indexed shape may hold is never given up',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:61:builder:createComponentUnsettingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee unsetting the control: certainly absent, where the old engine keeps it possibly present; a name the indexed shape may hold is never given up',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:70:builder:createComponentDisablingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee disabling the control, but an omission is taken from the trace only where both agree',
    1 => 'open-old:unfollowed_call ; known:flags:onever->ohappens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:34:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorOwnChildResolvesToItsType.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/Support/AbstractHookBaseControl.php:11:builder:createComponentForm' => 
  array (
    0 => 'old wrong: a subclass overrides a hook the abstract builder calls and adds no `footer` there (MAbstractHookOverrideFollowedDeeper::buildFooter()): the trace joins the concrete subclasses, the old engine claims the base\'s add certain',
    1 => 'name-new-only:agree ; name-new-only:note ; name-new-only:typeField ; footer:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:48:builder:createComponentSub' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:74:builder:createComponentInner' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:27:builder:createComponentEdit' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:34:handler#0:fill' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'class:Form->',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/VNestedCreateComponentResolves.php:14:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/VPropertyFetchReturnResolves.php:14:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:14:builder:createComponentProfile' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:28:handler#0:profileSucceeded' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Integration.php:31:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: an owner that is no container, its factory called directly (`$form = $this->createComponentForm()`), answered from what the factory returns: the trace knows the helpers\' names and both buttons of each replicator scoping, but opens the replicators\' own children it hands to code it does not read',
    1 => 'filter/age/from:flags:onevers13->onevers26 ; filter/age/to:flags:onevers13->onevers26 ; filter/bank/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/bank/brands[own]/class:Container->CustomReplicatorContainer ; filter/bank/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/bank/product_type:flags:onevers13->onevers26 ; filter/building_insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/building_insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/building_insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/building_insurance/product_type:flags:onevers13->onevers26 ; filter/business_license:flags:onevers13->onevers26 ; filter/car/open-old:dynamic_name ; filter/car/name-new-only:from ; filter/car/name-new-only:to ; filter/car/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/car/brands[own]/class:Container->CustomReplicatorContainer ; filter/car/brands[own]/open-new:unfollowed_call ; filter/car/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/client:type:Container/happens->CustomReplicatorContainer/happens ; filter/client[own]/class:Container->CustomReplicatorContainer ; filter/client[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers_type:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers_type[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers_type[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/driver_licence/driverLicence:flags:onevers13->onevers26 ; filter/driver_licence/id:flags:onevers13->onevers26 ; filter/driver_licence/use_driverLicence:flags:onevers13->onevers26 ; filter/education_level:flags:onevers13->onevers26 ; filter/electricity/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/electricity/brands[own]/class:Container->CustomReplicatorContainer ; filter/electricity/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/employment_type:flags:onevers13->onevers26 ; filter/exclude_groups:flags:onevers13->onevers26 ; filter/fixed_internet/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/fixed_internet/brands[own]/class:Container->CustomReplicatorContainer ; filter/fixed_internet/brands[own]/open-new:unfollowed_call ; filter/fixed_internet/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/gas/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/gas/brands[own]/class:Container->CustomReplicatorContainer ; filter/gas/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/id:flags:onevers13->onevers26 ; filter/insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/insurance/product_type:flags:onevers13->onevers26 ; filter/language:type:Container/happens->CustomReplicatorContainer/happens ; filter/language[own]/class:Container->CustomReplicatorContainer ; filter/language[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/last_login:flags:onevers13->onevers26 ; filter/mark/from:flags:onevers13->onevers26 ; filter/mark/to:flags:onevers13->onevers26 ; filter/mobile_phone/brand_id:flags:onevers13->onevers26 ; filter/mobile_phone/use_smartphone:flags:onevers13->onevers26 ; filter/motorbike/open-old:dynamic_name ; filter/motorbike/name-new-only:from ; filter/motorbike/name-new-only:to ; filter/motorbike/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/motorbike/brands[own]/class:Container->CustomReplicatorContainer ; filter/motorbike/brands[own]/open-new:unfollowed_call ; filter/motorbike/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/only_certified:flags:onevers13->onevers26 ; filter/recording:flags:onevers13->onevers26 ; filter/sazka/available:flags:onevers13->onevers26 ; filter/sazka/used:flags:onevers13->onevers26 ; filter/sex:flags:onevers13->onevers26 ; filter/tobacco/products_classic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic_type:flags:Ronevers13->onevers26 ; filter/tobacco/products_others:flags:onevers13->onevers26 ; filter/voice_tariff:type:Container/happens->CustomReplicatorContainer/happens ; filter/voice_tariff[row]/open-old:dynamic_name ; filter/voice_tariff[row]/name-new-only:contract ; filter/voice_tariff[own]/class:Container->CustomReplicatorContainer ; filter/voice_tariff[own]/open-new:unfollowed_call ; filter/voice_tariff[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:127:handler#0:process' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:147:handler#0:processPlain' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:161:handler#0:processInherited' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:16:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: a written value that is no literal is typed as anything a text control accepts (no scope)',
    1 => 'address/house_number:value:string->bool|float|int|string|Stringable',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:23:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children, open on both for different reasons (the row, traced with its owner, is equal)',
    1 => 'open-old:dynamic_method ; name-new-only:gone ; name-new-only:mobile ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call ; personal/name-new-only:nickname ; texts/open-old:container_reference ; texts/name-new-only:text_cz ; texts/name-new-only:text_en',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpaqueChainShape.php:28:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
);
