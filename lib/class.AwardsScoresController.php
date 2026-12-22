<?php
final class AwardsScoresController
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    private function url(string $action,$id,$returnid,array $params=[]): string {
        if (!$this->module->IsAdminModuleRequest()) { AwardsScoresContract::id($returnid); }
        return html_entity_decode($this->module->CreateLink($id,$action,$returnid,'',$params,'',true),ENT_QUOTES,'UTF-8');
    }
    private function fingerprint(): string {
        if ($this->module->IsAdminModuleRequest()) { return 'admin:'.$this->module->GetActorResolver()->resolveCentralAdmin()->getId(); }
        $api=$this->module->GetDependenciesGateway()->module('MAMS')->get_api();
        if (!$api->LoggedIn()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        return 'mams:'.AwardsScoresContract::id($api->LoggedInId());
    }
    private function form(string $action,$id,$returnid,array $scope): string {
        $operation=bin2hex(random_bytes(16)); $saved=$_SESSION['awardsscores_operations'] ?? [];
        foreach ($saved as $key=>$item) { if (($item['expires'] ?? 0)<time()) { unset($saved[$key]); } }
        if (count($saved)>=200) { $saved=array_slice($saved,-199,null,true); }
        $saved[$operation]=['action'=>$action,'actor'=>$this->fingerprint(),'scope'=>$scope,'expires'=>time()+7200]; $_SESSION['awardsscores_operations']=$saved;
        $form=$this->module->CreateFormStart($id,$action,$returnid,'post').\xt_utils::create_csrf_inputs();
        foreach ($scope+['operation_id'=>$operation] as $name=>$value) {
            $form.='<input type="hidden" name="'.htmlspecialchars($id.$name,ENT_QUOTES,'UTF-8').'" value="'.htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8').'">';
        }
        return $form;
    }
    private function validateOperation(string $action,array $params): string {
        AwardsScoresContract::requirePostToken(); $operation=AwardsScoresContract::key($params['operation_id'] ?? null);
        $saved=$_SESSION['awardsscores_operations'][$operation] ?? null;
        if (!is_array($saved) || $saved['action']!==$action || $saved['actor']!==$this->fingerprint() || $saved['expires']<time()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
        foreach ($saved['scope'] as $name=>$value) { if (AwardsScoresContract::id($params[$name] ?? null)!==$value) { throw new AwardsScoresJudgingAuthorizationException('denied'); } }
        return $operation;
    }
    private function render(string $kind,array $values,$name=''): void {
        $definition=$this->module->GetTemplateService()->load($name,$kind);
        $template=$this->module->CreateSmartyTemplate('cms_template:'.$definition->get_name()); $template->caching=false;
        foreach ($values+['mod'=>$this->module] as $key=>$value) { $template->assign($key,$value); }
        try { $template->display(); } finally { $template->clearAllAssign(); }
    }
    private function categoryConflict(int $assignmentId,$id,$returnid): string {
        $template=$this->module->CreateSmartyTemplate('category_conflict.tpl'); $template->caching=false;
        foreach (['mod'=>$this->module,'actionid'=>$id,'reason_id'=>$id.'conflict_reason_'.$assignmentId,
            'conflict_form'=>$this->form('conflict',$id,$returnid,['assignment_id'=>$assignmentId]),
            'form_end'=>$this->module->CreateFormEnd()] as $key=>$value) { $template->assign($key,$value); }
        try { return $template->fetch(); } finally { $template->clearAllAssign(); }
    }
    public function run(string $action,$id,array $params,$returnid): void {
        header('Cache-Control: no-store');
        try {
            if (in_array($action,['defaultadmin','save_settings'],true)) { $this->admin($action,$id,$params,$returnid); return; }
            if ($action==='default') {
                if ($this->module->IsAdminModuleRequest()) { throw new AwardsScoresJudgingAuthorizationException('denied'); }
                try { $this->module->GetActorResolver()->resolveRegionalOwner(); $action='manage'; }
                catch (AwardsScoresJudgingAuthorizationException $e) {
                    try { $this->module->GetActorResolver()->resolveJudge(); $action='portal'; }
                    catch (AwardsScoresJudgingAuthorizationException $ignored) { return; }
                }
            }
            $message='';
            $messageIsError=false;
            if ($action==='update_dashboard_profile') {
                header('Cache-Control: private, no-store');
                $this->module->GetAuthorizationService()->judge(false);
                $operation=$params['profile_operation'] ?? null;
                if (!is_string($operation)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
                $result=$this->module->GetDependenciesGateway()->judges()->GetDashboardProfileService()
                    ->submit($operation,$params,$_FILES[$id.'headshot'] ?? []);
                http_response_code($result['status']);
                $message=$result['message'];
                $messageIsError=$result['status']!==200;
                $action='portal';
                $params['dashboard_tab']='profile';
            }
            if (in_array($action,['invite','accept','decline','withdraw','conflict'],true)) {
                $operation=$this->validateOperation($action,$params); $service=$this->module->GetInvitationService();
                switch ($action) {
                    case 'invite': $result=$service->inviteJudge($params['event_id'] ?? null,$params['category_id'] ?? null,$params['judge_id'] ?? null,$operation); break;
                    case 'accept': $result=$service->acceptInvitation($params['assignment_id'] ?? null,$operation); break;
                    case 'decline': $result=$service->declineInvitation($params['assignment_id'] ?? null,$operation); break;
                    case 'withdraw': $result=$service->withdrawInvitation($params['assignment_id'] ?? null,$params['reason'] ?? '',$operation); break;
                    default: $result=$service->declareConflict($params['assignment_id'] ?? null,$params['reason'] ?? '',$operation);
                }
                $message=$this->module->Lang('operation_saved',$result['state']); $action=in_array($action,['invite','withdraw'],true)?'manage':'portal';
            }
            $portal=$this->module->GetPortalService();
            if ($action==='entry') {
                $detail=$portal->entry($params['entry_id'] ?? null);
                $detail['back_url']=$this->url('category',$id,$returnid,['event_id'=>$detail['event_id'],'category_id'=>$detail['category_id']]);
                $this->render('entry',['detail'=>$detail,'entries_assets_url'=>$this->module->GetDependenciesGateway()->entries()->GetModuleURLPath()],$params['template'] ?? ''); return;
            }
            $values=['mode'=>$action,'message'=>$message,'message_is_error'=>$messageIsError,'links'=>[],'invitations'=>[],'categories'=>[],'entries'=>[],'assignments'=>[],
                'head_events'=>[],'choices'=>[],'event'=>null,'terms_accepted'=>false,'entries_open'=>false,'invite_form'=>'','form_end'=>$this->module->CreateFormEnd(),'actionid'=>$id,'portal_url'=>$this->url('portal',$id,$returnid)];
            if ($action==='portal') {
                header('Cache-Control: private, no-store');
                $tab=$params['dashboard_tab'] ?? 'categories';
                if (!in_array($tab,['categories','profile'],true)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
                $this->module->GetAuthorizationService()->judge(false);
                $selected=isset($params['template']) ? ['template'=>$params['template']] : [];
                $values['dashboard_tab']=$tab;
                $values['categories_tab_url']=$this->url('portal',$id,$returnid,$selected);
                $values['profile_tab_url']=$this->url('portal',$id,$returnid,['dashboard_tab'=>'profile']+$selected);
                $values['links']=$portal->judgeLinks();
                $values['show_scoring_intro']=false;
                $profileService=$this->module->GetDependenciesGateway()->judges()->GetDashboardProfileService();
                $values['judge_first_name']=$profileService->getCurrentFirstName();
                if ($tab==='categories') { $values=array_replace($values,$portal->invitations()); }
                else {
                    $profileForms=function(string $operation,string $enctype) use($id,$returnid,$selected): string {
                        return $this->module->CreateFormStart($id,'update_dashboard_profile',$returnid,'post',$enctype,false,
                            'dashboard_'.$operation,['profile_operation'=>$operation]+$selected);
                    };
                    $values['profile_panel']=$profileService->render($id,$profileForms,$values['form_end']);
                }
                foreach ($values['invitations'] as &$invitation) {
                    $scope=['assignment_id'=>$invitation['assignment_id']];
                    $invitation['accept_form']=$invitation['can_respond']?$this->form('accept',$id,$returnid,$scope):'';
                    $invitation['decline_form']=$invitation['can_respond']?$this->form('decline',$id,$returnid,$scope):'';
                    $invitation['conflict_form']=''; // Kept empty for preserved legacy templates; action now accompanies entrants.
                    $invitation['category_url']=$invitation['entries_open']?$this->url('category',$id,$returnid,['event_id'=>$invitation['event_id'],'category_id'=>$invitation['category_id']]):'';
                    if ($invitation['progress'] && $invitation['progress']['scored']+$invitation['progress']['unscored']>0) {
                        $values['show_scoring_intro']=true;
                    }
                } unset($invitation);
                foreach ($values['head_events'] as &$headEvent) {
                    $headEvent['url']=$this->url('head',$id,$returnid,['event_id'=>$headEvent['event_id']]);
                } unset($headEvent);
                // Compatibility for customised legacy portals with one Head link.
                if (count($values['head_events'])===1) { $values['links']['head']=$values['head_events'][0]['url']; }
            } elseif ($action==='manage') {
                if (!isset($params['event_id']) && !$this->module->IsAdminModuleRequest()) {
                    $actor=$this->module->GetActorResolver()->resolveRegionalOwner();
                    $summary=$this->module->GetDependenciesGateway()->events()->GetEventService()->getCurrentOpenEventSummaryForRegion($actor->getRegionId());
                    if ($summary) { $params['event_id']=$summary['event_id']; }
                }
                $values=array_replace($values,$portal->management($params['event_id'] ?? null));
                if ($values['event']['status']==='open') { $values['invite_form']=$this->form('invite',$id,$returnid,['event_id'=>$values['event']['event_id']]); }
                foreach ($values['assignments'] as &$assignment) {
                    $assignment['withdraw_form']=$assignment['state']==='pending' && $values['event']['status']==='open'?$this->form('withdraw',$id,$returnid,['event_id'=>$values['event']['event_id'],'assignment_id'=>(int)$assignment['assignment_id']]):'';
                } unset($assignment);
            } elseif ($action==='head') {
                $values=array_replace($values,$portal->head($params['event_id'] ?? null));
                foreach ($values['categories'] as &$category) { $category['url']=$values['entries_open']?$this->url('category',$id,$returnid,['event_id'=>$values['event']['event_id'],'category_id'=>$category['category_id']]):''; } unset($category);
            } elseif ($action==='category') {
                [$queue,$navigation,$draft]=$this->module->GetJudgingService()->duringReadyOperation(function() use($params,$portal) {
                    $queue=$this->module->GetDependenciesGateway()->entries()->GetReadOnlyPresentationService()->getJudgingCategory($params['event_id'] ?? null,$params['category_id'] ?? null);
                    $navigation=$portal->draftNavigation($queue['event_id'],$queue['category_id']);
                    $draft=$navigation['card_id']===null ? null : $this->module->GetScoringService()->getOwnProgress($navigation['card_id']);
                    return [$queue,$navigation,$draft];
                });
                $conflictAssignment=$navigation['conflict_assignment_id'];
                $cardId=$navigation['card_id'];
                $values['category_header_actions']=$conflictAssignment===null?'':$this->categoryConflict($conflictAssignment,$id,$returnid);
                $values['scorecard_url']=$cardId===null?'':$this->url('scorecard',$id,$returnid,['card_id'=>$cardId]);
                if ($draft!==null) {
                    if ($draft['event_id']!==$queue['event_id'] || $draft['category_id']!==$queue['category_id'] ||
                        $draft['region_id']!==$queue['region_id'] || $draft['generation']!==$queue['generation']) {
                        throw new AwardsScoresJudgingConcurrencyException('stale_version');
                    }
                    $totals=$draft['entry_totals'];
                    $missing=array_flip($draft['missing_feedback_entry_ids']);
                    $required=array_flip($draft['feedback_required_entry_ids']);
                    $pending=array_flip($draft['feedback_pending_entry_ids']);
                    $feedbackAdded=array_flip($draft['feedback_added_entry_ids']);
                    foreach ($queue['entries'] as &$row) {
                        $entryId=$row['entry_id'];
                        $row['score']=$totals[$entryId] ?? null;
                        $row['top_three']=isset($required[$entryId]);
                        $row['missing_feedback']=isset($missing[$entryId]);
                        $row['feedback_pending']=isset($pending[$entryId]);
                        $row['feedback_added']=isset($feedbackAdded[$entryId]);
                        $row['wow']=$draft['wow_entry_id']===$entryId ? $draft['wow_points'] : null;
                        $row['score_url']=$this->url('score_entry',$id,$returnid,['card_id'=>$cardId,'entry_id'=>$entryId]);
                    }
                    unset($row);
                    $values['category_progress']=['scored'=>count($totals),'unscored'=>$draft['entry_count']-count($totals),
                        'wow_points'=>$draft['wow_points'],'ranked'=>$draft['ranked'],'feedback_missing'=>count($missing)];
                }
                $values['scores_assets_url']=$this->module->GetModuleURLPath();
                $values['entries']=$queue['entries'];
                foreach ($values['entries'] as &$entry) { $entry['url']=$this->url('entry',$id,$returnid,['entry_id'=>$entry['entry_id']]); } unset($entry);
                $queue['entries']=$values['entries']; $values['entry_category']=$queue;
                $values['entries_assets_url']=$this->module->GetDependenciesGateway()->entries()->GetModuleURLPath();
            } else { http_response_code(404); return; }
            $this->render('portal',$values,$params['template'] ?? '');
        } catch (\Throwable $e) {
            $status=$e instanceof AwardsScoresJudgingAuthorizationException || $e instanceof AwardsEntriesJudgingAuthorizationException ||
                $e instanceof AwardsJudgesJudgingAuthorizationException?403:
                ($e instanceof AwardsScoresJudgingValidationException || $e instanceof AwardsEntriesJudgingValidationException?400:($e instanceof AwardsScoresJudgingConcurrencyException?409:503));
            http_response_code($status); echo '<p role="alert">'.htmlspecialchars($this->module->Lang($status===409?'reload_required':'request_unavailable'),ENT_QUOTES,'UTF-8').'</p>';
        }
    }
    private function admin(string $action,$id,array $params,$returnid): void {
        $actor=$this->module->GetActorResolver()->resolveCentralAdmin();
        if ($action==='save_settings') {
            AwardsScoresContract::requirePostToken();
            if (!array_key_exists('portal_page_id',$params)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
            $this->module->GetSettingsService()->save($params['portal_page_id'],$actor,$params['judges_page_id'] ?? null);
        }
        $template=$this->module->CreateSmartyTemplate('defaultadmin.tpl'); $template->caching=false;
        $values=['settings'=>$this->module->GetSettingsService()->getSettings(),'capabilities'=>$this->module->GetJudgingService()->getCapabilities(),
            'form_start'=>$this->module->CreateFormStart($id,'save_settings',$returnid,'post'),'form_end'=>$this->module->CreateFormEnd(),
            'event_form'=>$this->module->CreateFormStart($id,'manage',$returnid,'get'),'csrf'=>\xt_utils::create_csrf_inputs(),'actionid'=>$id,'mod'=>$this->module];
        foreach ($values as $name=>$value) { $template->assign($name,$value); }
        try { $template->display(); } finally { $template->clearAllAssign(); }
    }
}
