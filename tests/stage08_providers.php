<?php
require __DIR__.'/support/native.php'; ascPrepare(); ascDispatch();
$deps=$scores->GetDependenciesGateway(); $deps->assertReady();
foreach (['AwardsEvents','AwardsEntries','AwardsJudges','MAMS','Regions','CMSMSExt'] as $name) {
    $saved=cms_utils::$modules[$name]; unset(cms_utils::$modules[$name]);
    ascCheck($service->getCapabilities()['reason']==='dependency_unavailable','Missing dependency '.$name);
    cms_utils::$modules[$name]=new class { public function GetVersion(){return '0.0.1';} };
    ascCheck($service->getCapabilities()['reason']==='dependency_unavailable','Old dependency '.$name); cms_utils::$modules[$name]=$saved;
}
$access=new AwardsEntriesJudgingAccessProviderRequest(); $entriesModule->SendEvent('JudgingAccessProviderRequested',['request'=>$access]);
ascCheck($access->getProvider() instanceof AwardsScoresJudgingAccessProvider,'Normal handler selects Scores access interface');
$participant=new AwardsEntriesJudgingParticipantProviderRequest(); $entriesModule->SendEvent('JudgingParticipantProviderRequested',['request'=>$participant]);
ascCheck($participant->getProvider() instanceof AwardsScoresJudgingParticipantProvider,'Normal handler selects Scores participant interface');
$request=$judges->GetParticipationProviderRequest();
ascCheck($request->getProvider() instanceof AwardsScoresParticipationProvider,'Normal handler selects Scores participation interface');
ascCheck($request->hasAcceptedParticipation(1,1)===['contract_version'=>1,'event_id'=>1,'judge_id'=>1,'accepted'=>false],'Foundation never publishes participation');
$event=ascEvent(); $context=$module->GetJudgingService()->getEventContext($event);
$scope=['event'=>$context,'category_id'=>4,'region_id'=>3,'entry_id'=>null,'content_revision'=>null,'generation'=>1];
$expected=['contract_version'=>1,'allowed'=>false,'role'=>null,'judge_id'=>null,'reason'=>'denied'];
foreach (['detail','profile','evidence','mark'] as $operation) {
    ascCheck($access->getProvider()->authorizeCategory($scope,['realm'=>'mams','id'=>21],$operation)===$expected,'No foundation category grant '.$operation);
    ascCheck($access->getProvider()->authorizeEntry(array_replace($scope,['entry_id'=>19,'content_revision'=>1]),['realm'=>'mams','id'=>21],$operation)===$expected,'No foundation Entry grant '.$operation);
}
ascRefuse(static function() use($access,$scope) { $access->getProvider()->authorizeCategory($scope+['actor'=>'admin'],['realm'=>'mams','id'=>21],'detail'); },'invalid_request');
foreach ([$access,$participant,$request] as $registration) {
    $provider=$registration->getProvider(); try { $registration->provide($provider); } catch(Throwable $ignored) {}
    ascRefuse(static function() use($registration) { $registration->getProvider(); },'provider_unavailable');
}
CMSMSExt\XTModule::$dispatch=null;
ascCheck($judges->GetParticipationProviderRequest()->getProvider()===null,'Module absence remains optional discovery'); ascDispatch();
$count=$db->GetOne('SELECT COUNT(*) FROM '.AwardsScoresContract::table('categories'));
ascCheck((string)$count==='0','Registration creates no sessions/bindings/cards');
foreach ([false,true,0,-1,1.2,'01','+1',' 1','2147483648',[],null] as $invalid) { ascRefuse(static function() use($invalid) { AwardsScoresContract::id($invalid); },'invalid_request'); }
ascCheck(AwardsScoresContract::id('2147483647')===2147483647,'Largest portable ID');
ascCheck(AwardsScoresContract::revision((string)PHP_INT_MAX)===PHP_INT_MAX,'Signed BIGINT exact');
ascRefuse(static function() { AwardsScoresContract::nextRevision(PHP_INT_MAX); },'stale_version');
// A foreign or constructed identity cannot become authority.
$actor=$scores->GetActorResolver()->resolveCentralAdmin(); $scores->allowed=false;
ascRefuse(static function() use($scores,$actor) { $scores->GetActorResolver()->revalidate($actor); },'denied'); $scores->allowed=true;
try { $service->duringReadyOperation(static function() { throw new LogicException('Readiness scope fixture'); }); }
catch (LogicException $e) { ascCheck($e->getMessage()==='Readiness scope fixture','Operation error propagates'); }
$savedEvents=cms_utils::$modules['AwardsEvents']; unset(cms_utils::$modules['AwardsEvents']);
ascRefuse(static function() use($service) { $service->assertReady(); },'dependency_unavailable');
ascCheck($service->getCapabilities()['ready']===false,'Explicit readiness remains fresh after a failed operation'); cms_utils::$modules['AwardsEvents']=$savedEvents;
$GLOBALS['CMS_ADMIN_PAGE']=false;
ascRefuse(static function() use($scores) { $scores->GetActorResolver()->resolveCentralAdmin(); },'denied');
$store->current=17;
$regional=$scores->GetActorResolver()->resolveRegionalOwner();
ascCheck($regional->getRegionId()===3,'Region comes from current Regions contract'); $regionService->current=4;
ascRefuse(static function() use($scores,$regional) { $scores->GetActorResolver()->revalidate($regional); },'denied'); $regionService->current=3;
echo 'Stage 08 providers/dependencies/actors: '.$GLOBALS['aej_checks']." checks passed.\n";
