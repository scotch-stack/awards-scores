<?php
require __DIR__.'/support/stage09.php';
$judge=as09NewJudge('Zulu'); $head=as09NewJudge('Alpha',4,true); $event=ascEvent(); $foreign=ascEvent();
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsEvents::QUESTION_REFERENCES_TABLE.' (event_id,question_id,scope,category_id,snapshot_points,created_at) VALUES (?,200,?,4,0,?)',[$event,'category',gmdate('Y-m-d H:i:s')]);
$inv=$scores->GetInvitationService(); $a=$inv->inviteJudge($event,4,$judge['judge_id'],bin2hex(random_bytes(16)));
$b=$inv->inviteJudge($event,4,$head['judge_id'],bin2hex(random_bytes(16)));
$entry=as09Entry($event); $draft=as09Entry($event,'Draft'); $changes=as09Entry($event,'Changes pending'); $foreignEntry=as09Entry($foreign);
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::CONTACTS_TABLE.' VALUES (44,?,?)',['Entrant Display','active']);
$db->Execute('INSERT INTO '.cms_db_prefix().AwardsContacts::BUSINESS_PROFILES_TABLE.' (contact_id,business_name,staff_count) VALUES (44,?,0)',['Live Business']);
$answer=(new AwardsEntriesAnswerRepository())->saveCurrent($entry,$event,4,'core',0,100,'Private <answer>',gmdate('Y-m-d H:i:s'));
$storage=new AwardsEntriesEvidenceStorageService($entriesModule,$assets); $storage->initialize();
(new ReflectionProperty($entriesModule,'evidence_storage_service'))->setValue($entriesModule,$storage);
$anchor=(new AwardsEntriesAnswerRepository())->requireUploadAnchor($entry,$event,4,'category',4,200,gmdate('Y-m-d H:i:s'));
$files=[];
foreach (['doc','docx'] as $extension) {
    $name=$storage->newStoredName($storage->newEntryDirectory(),$extension); $path=$storage->pathForStoredName($name,true); $body='Private Word '.$extension; file_put_contents($path,$body);
    $file=(new AwardsEntriesEvidenceRepository())->create(['entry_id'=>$entry,'answer_id'=>$anchor['answer_id'],'question_id'=>200,'evidence_position'=>count($files)+1,'stored_name'=>$name,
        'original_name'=>'Evidence.'.$extension,'file_extension'=>$extension,'mime_type'=>'application/octet-stream','file_size_bytes'=>strlen($body),'sha256'=>hash('sha256',$body),'attached_at'=>gmdate('Y-m-d H:i:s')]);
    $files[]=['id'=>$file['evidence_id'],'path'=>$path,'body'=>$body];
}
$read=$entriesModule->GetJudgingService(); as09Login($judge);
as09Refuse(fn()=>$read->getEntryDetail($entry),'denied');
$judgeCard=$inv->acceptInvitation($a['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
$queue=$read->listCategoryEntries($event,4); ascCheck(array_column($queue['entries'],'entry_id')===[$entry],'Only coherent submitted Judge-ready entry');
$detail=$read->getEntryDetail($entry);
ascCheck($detail['answers'][0]['value']==='Private <answer>' && $detail['recipe']['questions'][0]['snapshot_points']===17,'Current answer/exact frozen maximum');
ascCheck($detail['business_profile']['fields']['business_name']==='Live Business','Real nonrecursive Contacts profile integration');
foreach ($files as $file) { $prepared=$read->prepareEvidenceDownload($file['id']); ascCheck($prepared['path']===$file['path'] && file_get_contents($prepared['path'])===$file['body'],'Assigned Word integrity '.$file['id']); }
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error); if (!$socket) { throw new RuntimeException($error); } $address=stream_socket_get_name($socket,false); fclose($socket);
$env=getenv(); $env['AEJ_WORKER_PREFIX']=cms_db_prefix(); $env['ASC_FIXTURE_ASSETS']=$assets; $env['AS09_HTTP_FIXTURE']='1'; $env['AS09_HTTP_JUDGE']=(string)$judge['judge_id']; $env['AS09_HTTP_STORAGE']=$entriesModule->GetPreference(AwardsEntries::EVIDENCE_STORAGE_ROOT_PREFERENCE);
$http=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/support/stage09_http.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$httpPipes,null,$env,['bypass_shell'=>true]);
if (!is_resource($http)) { throw new RuntimeException('Cannot start isolated HTTP worker'); }
register_shutdown_function(static function() use(&$http,$httpPipes) { if (is_resource($http)) { proc_terminate($http); foreach ($httpPipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } } proc_close($http); $http=null; } });
$ready=false; for ($i=0;$i<100;$i++) { $connection=@stream_socket_client('tcp://'.$address,$errno,$error,0.1); if ($connection) { fclose($connection); $ready=true; break; } usleep(20000); } ascCheck($ready,'Real evidence HTTP worker ready');
$get=static function($query) use($address) { $body=file_get_contents('http://'.$address.'/?'.$query,false,stream_context_create(['http'=>['ignore_errors'=>true,'timeout'=>180]])); return [$body,$http_response_header]; };
foreach ($files as $file) {
    [$body,$headers]=$get('cntnt01evidence_id='.$file['id']); $text=strtolower(implode("\n",$headers));
    ascCheck(strpos($headers[0],'200')!==false && $body===$file['body'],'Actual assigned Word download bytes: '.$headers[0].' '.substr($body,0,300));
    foreach (['content-type: application/octet-stream','content-disposition: attachment;','x-content-type-options: nosniff','cache-control: private, no-store'] as $expected) { ascCheck(strpos($text,$expected)!==false,'Real evidence header '.$expected); }
}
[$body,$headers]=$get('cntnt01evidence_id=01'); ascCheck(strpos($headers[0],'400')!==false && $body==='Evidence unavailable.','Forged evidence identifier refused by delivery action');
foreach ([$draft,$changes,$foreignEntry] as $id) { as09Refuse(fn()=>$read->getEntryDetail($id),'denied'); }
ascCheck($read->authorizeEntryAccess($entry,'mark')['requester']['realm']==='judge','Own accepted, editable draft passes the Entries mark access check');
$db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2099-01-01 00:00:00','2099-02-01 00:00:00',$event]);
ascCheck(count($scores->GetPortalService()->invitations()['invitations'])===1,'Early invitations remain visible');
as09Refuse(fn()=>$read->getEntryDetail($entry),'denied'); as09Refuse(fn()=>$read->prepareEvidenceDownload($files[0]['id']),'denied');
[$body,$headers]=$get('cntnt01evidence_id='.$files[0]['id']); ascCheck(strpos($headers[0],'403')!==false && $body==='Evidence unavailable.','Saved HTTP evidence URL refused when closing date moves into future');
$db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE.' SET applications_close_at=?,judging_deadline_at=? WHERE event_id=?',['2026-06-01 17:00:00','2026-06-29 17:00:00',$event]);
ascCheck($read->getEntryDetail($entry)['entry_id']===$entry,'Expired soft judging deadline does not stop reads');
as09Manager(); $module->GetJudgingService()->appointHeadJudge($event,$head['judge_id'],AwardsEventActor::admin(7));
as09Login($head);
ascCheck($read->getEntryDetail($entry)['entry_id']===$entry,'Current Head oversight works without accepted category');
as09Refuse(fn()=>$read->getEntryDetail($foreignEntry),'denied');
as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'mark'),'denied');
$otherCard=$inv->acceptInvitation($b['assignment_id'],bin2hex(random_bytes(16)))['card_id'];
$public=$judges->GetPublicOutputService()->listForEvent($event);
ascCheck(array_column($public,'surname')===['Alpha','Zulu'],'Real provider publication is surname sorted/deduplicated');
foreach ($public as $row) { ascCheck(array_keys($row)===['judge_id','display_name','surname','company_name','biography','website_url','second_website_url','linkedin_url','headshot_url'],'Only published public fields'); }
as09Login($judge); $_SERVER['REQUEST_METHOD']='GET';
[$status,$html]=as09Action('category',['event_id'=>$event,'category_id'=>4]);
$dom=new DOMDocument(); @$dom->loadHTML($html); $xp=new DOMXPath($dom); $forms=$xp->query('//header//form[@action="conflict"]');
ascCheck($status===200 && $forms->length===1,'Assigned Word reader obtains the actual category-header conflict form');
$post=[]; foreach ($xp->query('.//input[@type="hidden"]',$forms->item(0)) as $input) { $post[$input->getAttribute('name')]=$input->getAttribute('value'); }
$post['m1_reason']='Initial conflict'; $params=[];
foreach ($post as $key=>$value) { if (strpos($key,'m1_')===0) { $params[substr($key,3)]=$value; } }
$_POST=$post; $_SERVER['REQUEST_METHOD']='POST'; [$status,$html]=as09Action('conflict',$params);
ascCheck($status===200 && strpos($html,'Status: conflicted')!==false,'Actual protected header form declares initial conflict');
$_POST=[]; $_SERVER['REQUEST_METHOD']='GET';
as09Refuse(fn()=>$read->getEntryDetail($entry),'denied'); as09Refuse(fn()=>$read->prepareEvidenceDownload($files[0]['id']),'denied');
[$body,$headers]=$get('cntnt01evidence_id='.$files[0]['id']);
ascCheck(strpos($headers[0],'403')!==false && $body==='Evidence unavailable.','Saved HTTP Word URL revoked after actual initial conflict');
as09Manager();
$module->GetJudgingService()->appointHeadJudge($event,$judge['judge_id'],AwardsEventActor::admin(7));
as09Login($judge);
$headEntry = $read->getEntryDetail($entry);
ascCheck($read->authorizeEntryAccess($entry,'detail')['requester']['realm']==='head_judge' &&
    $headEntry['business_profile']['fields']['business_name']==='Live Business' &&
    $headEntry['answers'][0]['value']==='Private <answer>',
    'Head appointment permits the conflicted requester to read the entry and profile through the owner interfaces');
[$body,$headers]=$get('cntnt01evidence_id='.$files[0]['id']);
ascCheck(strpos($headers[0],'200')!==false && $body===$files[0]['body'] &&
    str_contains(strtolower(implode("\n",$headers)),'cache-control: private, no-store'),
    'The real evidence URL delivers as a private download to the current conflicted Head');
as09Refuse(fn()=>$read->authorizeEntryAccess($entry,'mark'),'denied');
ascCheck(as09Action('score_entry',['card_id'=>$judgeCard,'entry_id'=>$entry])[0]===403 &&
    as09Action('score_entry',['card_id'=>$otherCard,'entry_id'=>$entry])[0]===403 &&
    !$scores->GetParticipationProvider()->hasAcceptedParticipation($event,$judge['judge_id'])['accepted'],
    'Head reads do not restore the conflicted card, expose another draft or restore accepted participation');
as09Refuse(fn()=>$read->getEntryDetail($foreignEntry),'denied');
as09Manager();
$module->GetJudgingService()->appointHeadJudge($event,$head['judge_id'],AwardsEventActor::admin(7));
as09Login($judge);
as09Refuse(fn()=>$read->getEntryDetail($entry),'denied');
[$body,$headers]=$get('cntnt01evidence_id='.$files[0]['id']);
ascCheck(strpos($headers[0],'403')!==false && $body==='Evidence unavailable.',
    'Replacing the Head revokes the former Head’s saved evidence URL while their category conflict remains');
as09Manager(); $module->GetJudgingService()->appointHeadJudge($event,null,AwardsEventActor::admin(7)); as09Login($head);
// Accepted assignment survives loss of Head; other unassigned categories do not.
ascCheck($read->getEntryDetail($entry)['entry_id']===$entry,'Own accepted assignment remains independent of Head appointment');
$store->users[$head['mams_user_id']]['eligible']=false; as09Refuse(fn()=>$read->prepareEvidenceDownload($files[0]['id'])); $store->users[$head['mams_user_id']]['eligible']=true;
CMSMSExt\XTModule::$dispatch=null; as09Refuse(fn()=>$read->getEntryDetail($entry),'provider_unavailable'); as09Dispatch();
$db->Execute('UPDATE '.cms_db_prefix().AwardsEvents::EVENTS_TABLE." SET status='closed' WHERE event_id=?",[$event]); as09Refuse(fn()=>$read->getEntryDetail($entry),'denied');
$timingFile=$assets.'/stage09_http_times.log';
if (is_file($timingFile)) { echo 'Stage 09 HTTP action seconds (fixture bootstrap excluded): '.implode(', ',array_filter(explode("\n",trim(file_get_contents($timingFile)))))."\n"; }
echo 'Stage 09 real Entry/profile/Word/Head/public access: '.$GLOBALS['aej_checks']." checks passed.\n";
