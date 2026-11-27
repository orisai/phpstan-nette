<?php declare(strict_types = 1);

// phpcs:ignoreFile

return array (
  'Unit/Forms/Component/Fixtures/DumpType/ClassFactoryServiceOneHop.php:40:builder:createComponentInner' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CmFormLevelShapeCarries.php:33:local$form:render' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CmFormLevelShapeCarries.php:39:local$open:render' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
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
  'Unit/Forms/Component/Fixtures/DumpType/ForeachInnerResolves.php:26:local$item:go' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MButtonGetFormInClickHandler.php:34:local$form:saveClicked' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:43:builder:createComponentLater' => 
  array (
    0 => 'both open, for another reason: a callback proven to run later is a maybe arm of the trace, which the builder\'s closed shape leaves out: the read takes the indexed shape with the name possibly there (ShapePrecision::withPossiblyAdded(), G-1)',
    1 => 'name-new-only:viaLater',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:45:local$form:createComponentLater' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'name-new-only:viaLater',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MClosureLocalFactoryDoesNotPollute.php:78:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: class,name-new,name-old',
    1 => 'class:CtorForm_MClosureLocalFactory->ApplicationForm ; name-old-only:ctorPolluted ; name-old-only:extra ; name-new-only:base ; name-new-only:own',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MClosureUseFormInRepCallback.php:19:local$item:createComponentForm' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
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
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:97:local$form:createComponentOnControl' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:callback_timing ; name-old-only:viaButton',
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
  'Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:40:builder:createComponentWritten' => 
  array (
    0 => 'traced does not know: deliberate, not blocking: a local a function writes through a by-reference argument (settype()) has no literal name for the trace, which opens the form for a dynamic name (every other name possibly there, a read of one possibly missing) where the old engine reads the scope and closes it with `typed`: the trace claims less, never more',
    1 => 'open-new:dynamic_name ; name-old-only:typed',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:42:local$form:createComponentWritten' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:typed',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MNestedCreateComponentResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:51:class#0:process' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:20:builder:createComponentForm' => 
  array (
    0 => 'old wrong: setRequired() inside a condition requires nothing unconditionally (FormValuesParityTest::testTheModifiersTheFormsDomainModels)',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:22:local$form:createComponentForm' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:35:builder:createComponentMutated' => 
  array (
    0 => 'both open, for another reason: a child the trace holds where the old engine closes the container: their join, opened',
    1 => 'open-old:container_reference ; box/name-new-only:late',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:37:local$form:createComponentMutated' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unfollowed_call ; box/name-new-only:late',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:64:local$form:go' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:68:local$mutated:go' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPropertyFetchReturnResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:27:local$other:createComponentForm' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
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
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:54:local$form:createComponentRemovingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:61:builder:createComponentUnsettingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee unsetting the control: certainly absent, where the old engine keeps it possibly present; a name the indexed shape may hold is never given up',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:63:local$form:createComponentUnsettingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:70:builder:createComponentDisablingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee disabling the control, but an omission is taken from the trace only where both agree',
    1 => 'open-old:unfollowed_call ; known:flags:onever->ohappens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:72:local$form:createComponentDisablingCallee' => 
  array (
    0 => 'unclassified: flags-omission,open-old',
    1 => 'open-old:unfollowed_call ; known:flags:onever->ohappens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MVariableChaseFromForLoopOffset.php:21:local$userRow:createComponentForm' => 
  array (
    0 => 'unclassified: class,name-new,name-old,open-new',
    1 => 'class:FormContainer->Container ; open-new:unresolved_origin ; name-old-only:username ; name-new-only:0',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MVariableChaseFromReplicatorOffset.php:21:local$row:createComponentForm' => 
  array (
    0 => 'unclassified: class,name-old,open-new',
    1 => 'class:FormContainer->Container ; open-new:unresolved_origin ; name-old-only:username',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:17:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: open-old,presence-maybe',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:34:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:36:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: open-old,presence-maybe',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorForeachResolves.php:26:local$item:go' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorSetFactoryReplacesRowFactory.php:19:local$form:replaced' => 
  array (
    0 => 'unclassified: name-new,row',
    1 => 'rep[row]/name-old-only:third ; rep[row]/name-new-only:first ; rep[own]/name-new-only:0',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorSetFactoryReplacesRowFactory.php:35:local$form:replacedOnSomePath' => 
  array (
    0 => 'unclassified: name-new,open-old,row',
    1 => 'open-old:non_enumerable_closure ; rep[row]/open-old:container_reference ; rep[row]/name-new-only:first ; rep[own]/name-new-only:0',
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
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:16:local$form:createComponentProfile' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:28:handler#0:profileSucceeded' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:228:local$form:processBuilt' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:container_reference ; open-new:unfollowed_call ; extra/open-new:unfollowed_call ; lines[own]/class:->CustomReplicatorContainer ; lines[own]/open-old:container_reference ; lines[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:402:local$form:createComponentItems' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Inference/Fixtures/Integration.php:31:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: an owner that is no container, its factory called directly (`$form = $this->createComponentForm()`), answered from what the factory returns: the trace knows the helpers\' names and both scoping buttons of each of the 13 replicators (26, the old engine counts 13), but a slot\'s scope flags keep the old engine\'s answer',
    1 => 'filter/age/from:flags:onevers13->onevers26 ; filter/age/to:flags:onevers13->onevers26 ; filter/bank/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/bank/brands[own]/class:Container->CustomReplicatorContainer ; filter/bank/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/bank/product_type:flags:onevers13->onevers26 ; filter/building_insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/building_insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/building_insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/building_insurance/product_type:flags:onevers13->onevers26 ; filter/business_license:flags:onevers13->onevers26 ; filter/car/open-old:dynamic_name ; filter/car/name-new-only:from ; filter/car/name-new-only:to ; filter/car/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/car/brands[own]/class:Container->CustomReplicatorContainer ; filter/car/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/client:type:Container/happens->CustomReplicatorContainer/happens ; filter/client[own]/class:Container->CustomReplicatorContainer ; filter/client[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers_type:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers_type[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers_type[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/driver_licence/driverLicence:flags:onevers13->onevers26 ; filter/driver_licence/id:flags:onevers13->onevers26 ; filter/driver_licence/use_driverLicence:flags:onevers13->onevers26 ; filter/education_level:flags:onevers13->onevers26 ; filter/electricity/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/electricity/brands[own]/class:Container->CustomReplicatorContainer ; filter/electricity/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/employment_type:flags:onevers13->onevers26 ; filter/exclude_groups:flags:onevers13->onevers26 ; filter/fixed_internet/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/fixed_internet/brands[own]/class:Container->CustomReplicatorContainer ; filter/fixed_internet/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/gas/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/gas/brands[own]/class:Container->CustomReplicatorContainer ; filter/gas/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/id:flags:onevers13->onevers26 ; filter/insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/insurance/product_type:flags:onevers13->onevers26 ; filter/language:type:Container/happens->CustomReplicatorContainer/happens ; filter/language[own]/class:Container->CustomReplicatorContainer ; filter/language[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/last_login:flags:onevers13->onevers26 ; filter/mark/from:flags:onevers13->onevers26 ; filter/mark/to:flags:onevers13->onevers26 ; filter/mobile_phone/brand_id:flags:onevers13->onevers26 ; filter/mobile_phone/use_smartphone:flags:onevers13->onevers26 ; filter/motorbike/open-old:dynamic_name ; filter/motorbike/name-new-only:from ; filter/motorbike/name-new-only:to ; filter/motorbike/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/motorbike/brands[own]/class:Container->CustomReplicatorContainer ; filter/motorbike/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/only_certified:flags:onevers13->onevers26 ; filter/recording:flags:onevers13->onevers26 ; filter/sazka/available:flags:onevers13->onevers26 ; filter/sazka/used:flags:onevers13->onevers26 ; filter/sex:flags:onevers13->onevers26 ; filter/tobacco/products_classic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic_type:flags:Ronevers13->onevers26 ; filter/tobacco/products_others:flags:onevers13->onevers26 ; filter/voice_tariff:type:Container/happens->CustomReplicatorContainer/happens ; filter/voice_tariff[row]/open-old:dynamic_name ; filter/voice_tariff[row]/name-new-only:contract ; filter/voice_tariff[own]/class:Container->CustomReplicatorContainer ; filter/voice_tariff[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Inference/Fixtures/Integration.php:33:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: name-new,open-old,row,scope,type',
    1 => 'filter/age/from:flags:onevers13->onevers26 ; filter/age/to:flags:onevers13->onevers26 ; filter/bank/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/bank/brands[own]/class:Container->CustomReplicatorContainer ; filter/bank/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/bank/product_type:flags:onevers13->onevers26 ; filter/building_insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/building_insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/building_insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/building_insurance/product_type:flags:onevers13->onevers26 ; filter/business_license:flags:onevers13->onevers26 ; filter/car/open-old:unfollowed_call ; filter/car/name-new-only:from ; filter/car/name-new-only:to ; filter/car/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/car/brands[own]/class:Container->CustomReplicatorContainer ; filter/car/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/client:type:Container/happens->CustomReplicatorContainer/happens ; filter/client[own]/class:Container->CustomReplicatorContainer ; filter/client[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/disable_employers_type:type:Container/happens->CustomReplicatorContainer/happens ; filter/disable_employers_type[own]/class:Container->CustomReplicatorContainer ; filter/disable_employers_type[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/driver_licence/driverLicence:flags:onevers13->onevers26 ; filter/driver_licence/id:flags:onevers13->onevers26 ; filter/driver_licence/use_driverLicence:flags:onevers13->onevers26 ; filter/education_level:flags:onevers13->onevers26 ; filter/electricity/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/electricity/brands[own]/class:Container->CustomReplicatorContainer ; filter/electricity/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/employment_type:flags:onevers13->onevers26 ; filter/exclude_groups:flags:onevers13->onevers26 ; filter/fixed_internet/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/fixed_internet/brands[own]/class:Container->CustomReplicatorContainer ; filter/fixed_internet/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/gas/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/gas/brands[own]/class:Container->CustomReplicatorContainer ; filter/gas/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/id:flags:onevers13->onevers26 ; filter/insurance/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/insurance/brands[own]/class:Container->CustomReplicatorContainer ; filter/insurance/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/insurance/product_type:flags:onevers13->onevers26 ; filter/language:type:Container/happens->CustomReplicatorContainer/happens ; filter/language[own]/class:Container->CustomReplicatorContainer ; filter/language[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/last_login:flags:onevers13->onevers26 ; filter/mark/from:flags:onevers13->onevers26 ; filter/mark/to:flags:onevers13->onevers26 ; filter/mobile_phone/brand_id:flags:onevers13->onevers26 ; filter/mobile_phone/use_smartphone:flags:onevers13->onevers26 ; filter/motorbike/open-old:unfollowed_call ; filter/motorbike/name-new-only:from ; filter/motorbike/name-new-only:to ; filter/motorbike/brands:type:Container/happens->CustomReplicatorContainer/happens ; filter/motorbike/brands[own]/class:Container->CustomReplicatorContainer ; filter/motorbike/brands[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens ; filter/only_certified:flags:onevers13->onevers26 ; filter/recording:flags:onevers13->onevers26 ; filter/sazka/available:flags:onevers13->onevers26 ; filter/sazka/used:flags:onevers13->onevers26 ; filter/sex:flags:onevers13->onevers26 ; filter/tobacco/products_classic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic:flags:onevers13->onevers26 ; filter/tobacco/products_electronic_type:flags:Ronevers13->onevers26 ; filter/tobacco/products_others:flags:onevers13->onevers26 ; filter/voice_tariff:type:Container/happens->CustomReplicatorContainer/happens ; filter/voice_tariff[row]/open-old:unfollowed_call ; filter/voice_tariff[row]/name-new-only:contract ; filter/voice_tariff[own]/class:Container->CustomReplicatorContainer ; filter/voice_tariff[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Inference/Fixtures/InvalidCode.php:221:local$form:setValueArrayOnIntegerRuledRejectedLikeAddInteger' => 
  array (
    0 => 'unclassified: other',
    1 => 'i:value:int|string->array{1, 2}|int|string',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:180:local$form:ce19' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'name-new-only:nope',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:188:local$form:ce20' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'name-new-only:Sub',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:37:local$form:ce03' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'name-new-only:sub',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:149:local$form:ec16' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'rows[own]/name-new-only:nope',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:191:local$form:ec19' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:container_reference ; rows[own]/name-new-only:nope',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:205:local$form:ec20' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:container_reference ; rows[own]/name-new-only:0',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:333:local$form:ec31' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:onever->ohappens',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:345:local$form:ec32' => 
  array (
    0 => 'unclassified: flags-omission,open-old',
    1 => 'open-old:container_reference ; a:flags:onever->ohappens',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/FormAdds.php:34:local$form:classFromTagWhenNothingIsReturned' => 
  array (
    0 => 'unclassified: other',
    1 => 'note:class:Nette\\Forms\\Controls\\TextArea->Nette\\Forms\\Controls\\TextInput',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/FormAdds.php:81:local$form:repeatedTagAddsBoth' => 
  array (
    0 => 'unclassified: other',
    1 => 'two:value:int|string|null->string ; two:validated:int|string|null->string ; two:class:Nette\\Forms\\Controls\\SelectBox->Nette\\Forms\\Controls\\TextInput',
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
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:225:local$form:attach' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:16:builder:createComponentForm' => 
  array (
    0 => 'old wrong: the builder calls loadDefaultValues(), which writes the int property into the text control: it reads back as written (`int|string`) until a submission replaces it; the old engine does not follow the write and gives `string`',
    1 => 'address/house_number:value:string->int|string',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:18:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: open-old,other',
    1 => 'open-old:unfollowed_call ; address/house_number:value:string->int|string',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:23:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children, open on both for different reasons (the row, traced with its owner, is equal)',
    1 => 'open-old:dynamic_method ; name-new-only:gone ; name-new-only:mobile ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; personal/name-new-only:nickname ; texts/open-old:container_reference ; texts/name-new-only:text_cz ; texts/name-new-only:text_en',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:25:local$form:createComponentForm' => 
  array (
    0 => 'unclassified: name-new,open-old,row',
    1 => 'open-old:dynamic_method ; name-new-only:always ; name-new-only:early ; name-new-only:gone ; name-new-only:half ; name-new-only:late ; name-new-only:leaving ; name-new-only:mobile ; name-new-only:phone ; items[row]/open-old:unfollowed_call ; items[row]/name-new-only:text_cz ; items[row]/name-new-only:text_en ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; personal/name-new-only:nickname ; texts/open-old:container_reference ; texts/name-new-only:text_cz ; texts/name-new-only:text_en',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpaqueChainShape.php:28:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpenShapeNoFalsePositive.php:33:local$form:removeVariableComponentOpensShape' => 
  array (
    0 => 'unclassified: open-old,presence-maybe',
    1 => 'open-old:unknown_removal ; plain:presence:happens->maybe',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpenShapeNoFalsePositive.php:42:local$form:unsetDynamicKeyOpensShape' => 
  array (
    0 => 'unclassified: open-old,presence-maybe',
    1 => 'open-old:unknown_removal ; plain:presence:happens->maybe',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ReadPointGuards.php:85:local$edit:succeeded' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ReadPointGuards.php:92:local$twice:succeeded' => 
  array (
    0 => 'traced does not know: no shape',
    1 => 'new-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:14:local$form:tp01' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:late',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:42:local$form:tp04' => 
  array (
    0 => 'unclassified: flags-omission,name-old',
    1 => 'name-old-only:other ; inside:flags:onever->Ronever',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/Write.php:23:local$form:g8_02' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:string->5|string',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/Write.php:39:local$form:g8_04' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:string->array{1, 2}|string',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Aliases.php:27:local$form:g6_03' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:1031:local$form:g11_col_13' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:1039:local$form:g11_col_14' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:103:local$form:g11_text_12' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:non-empty-string|null->string|null',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:1047:local$form:g11_col_15' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:1055:local$form:g11_col_16' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:111:local$form:g11_text_13' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:non-empty-string|null->string|null',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:135:local$form:g11_text_16' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:non-empty-string|null->string|null',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:495:local$form:g11_cb_13' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:503:local$form:g11_cb_14' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:511:local$form:g11_cb_15' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:519:local$form:g11_cb_16' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:623:local$form:g11_sel_13' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:631:local$form:g11_sel_14' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:639:local$form:g11_sel_15' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:647:local$form:g11_sel_16' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:79:local$form:g11_text_09' => 
  array (
    0 => 'unclassified: other',
    1 => 'a:value:non-empty-string|null->string|null',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:879:local$form:g11_date_13' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:887:local$form:g11_date_14' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:895:local$form:g11_date_15' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/Asymmetry.php:903:local$form:g11_date_16' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/OpaqueSlotOffset.php:32:local$form:opaqueSlotResolvesItsControlClass' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'a:flags:onever->Ronever ; c:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/OpaqueSlotOffset.php:43:local$form:opaqueSlotInsideAContainerResolvesToo' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'outer/c:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/OpaqueSlotOffset.php:57:local$form:opaqueSlotAssignedFromOutsideResolvesToo' => 
  array (
    0 => 'unclassified: flags-omission,open-old,type',
    1 => 'open-old:unresolved_origin ; a:type:BaseControl/happens-> ; c:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/OpaqueSlotOffset.php:70:local$form:aNameNoChannelHoldsIsUnaffected' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'c:flags:Ronever->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Type/RuleCast.php:268:local$form:separateStatementControlEscapesToHelperOpens' => 
  array (
    0 => 'unclassified: flags-omission,open-old,other,type',
    1 => 'open-old:form_aliased ; c:value:*->non-empty-string|null ; c:validated:*->non-empty-string|null ; c:flags:onever->Nonever ; c:class:->Nette\\Forms\\Controls\\TextInput ; c:type:TextInput/happens->',
  ),
  'Unit/Forms/Inference/Fixtures/Type/RuleCast.php:287:local$form:conditionalBranchNullableMaybeNull' => 
  array (
    0 => 'traced does not know: a disabler the old engine reads',
    1 => 'c:flags:Nonever->onever',
  ),
);
