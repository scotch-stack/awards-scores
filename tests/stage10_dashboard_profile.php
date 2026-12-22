<?php
/** Actual Scores actions with the AwardsJudges self-profile component. */
require __DIR__.'/support/stage09.php';

function dashboardProfileForms(string $html): array
{
    $document = new DOMDocument();
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    $forms = [];
    foreach ($xpath->query('//form[@action="update_dashboard_profile"]') as $form) {
        $fields = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $name = $fields['m1_profile_operation'];
        $forms[$name] = ['params'=>array_intersect_key($fields,['m1_edit_version'=>1,'m1_judge_id'=>1]),
            'token'=>array_intersect_key($fields,['xt_csrf_name'=>1,'xt_csrf_token'=>1]),'enctype'=>$form->getAttribute('enctype')];
    }
    return $forms;
}

$post = static function (string $operation,array $form,array $extra=[]): array {
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=$form['token'];
    $params=['profile_operation'=>$operation];
    foreach ($form['params'] as $name=>$value) { $params[substr($name,3)]=$value; }
    return as09Action('update_dashboard_profile',$extra+$params);
};

$judge = as09NewJudge('Profile');
$other = as09NewJudge('Other');
$scores->GetSettingsService()->save(23,$scores->GetActorResolver()->resolveCentralAdmin(),26);
as09Login($judge);
$scores->GetJudgingService()->duringReadyOperation(function () use ($judge,$other,$scores,$judges,$db,$post) {
    [$status,$dashboard] = as09Action('portal');
    ascCheck($status===200 && str_contains($dashboard,'Welcome back, Test') &&
        !str_contains($dashboard,'Welcome back, Test Profile'),'Welcome uses the authenticated first-name field');
    [$status,$html] = as09Action('portal',['dashboard_tab'=>'profile']);
    $forms = dashboardProfileForms($html);
    ascCheck($status===200 && count($forms)===3 && isset($forms['save_profile'],$forms['save_preferences'],$forms['upload_headshot']) &&
        $forms['upload_headshot']['enctype']==='multipart/form-data','Profile tab renders and targets save, preferences, and headshot forms');
    ascCheck(str_contains($html,'dashSideCol') && str_contains($html,'Private training') && str_contains($html,'/page/24') && str_contains($html,'/page/25') &&
        str_contains($html,'/page/26') && !str_contains($html,'Scored:'),'Agreement and validated training links appear in the sidebar');
    [$otherStatus,$otherCopy] = as09Action('portal',['dashboard_tab'=>'profile','judge_id'=>$other['judge_id']]);
    ascCheck($otherStatus===200 && str_contains($otherCopy,'value="Profile"') && !str_contains($otherCopy,'value="Other"'),'The profile read always stays on the logged-in judge');
    $_SERVER['REQUEST_METHOD']='GET';
    ascCheck(as09Action('update_dashboard_profile',['profile_operation'=>'save_profile'])[0]===403,'GET cannot mutate a dashboard profile');
    $data=['first_name'=>'Mary Jane','last_name'=>'Profile','company_name'=>'Sample and Co','biography'=>'<p>Biography.</p>'];
    [$status,$saved] = $post('save_profile',$forms['save_profile'],$data);
    ascCheck($status===200 && str_contains($saved,'Welcome back, Mary Jane') && str_contains($saved,'value="Sample and Co"') &&
        isset(dashboardProfileForms($saved)['save_profile']),'Saving through Judges returns to the profile tab with the confirmed name');
    ascCheck($post('save_profile',$forms['save_profile'],$data)[0]===403,'Consumed dashboard form token cannot be replayed');
    $fresh = dashboardProfileForms($saved);
    ascCheck($post('save_profile',$fresh['save_profile'],['judge_id'=>$other['judge_id']]+$data)[0]===403,'Valid token cannot address another judge');
    [, $current] = as09Action('portal',['dashboard_tab'=>'profile']);
    $fresh = dashboardProfileForms($current);
    [$status,$conflict] = $post('save_profile',$fresh['save_profile'],['edit_version'=>$forms['save_profile']['params']['m1_edit_version']]+$data);
    ascCheck($status===409 && str_contains($conflict,'role="alert"') && str_contains($conflict,'Mary Jane') &&
        isset(dashboardProfileForms($conflict)['save_profile']),'A stale update alerts and keeps the current editor visible');
    $preferences = dashboardProfileForms($conflict)['save_preferences'];
    ascCheck($post('save_preferences',$preferences,['available'=>'0','cross_region'=>'0'])[0]===200,'Existing availability workflow works in the tab');
    $ownerProfile = $judges->GetProfileService()->get($judge['judge_id'],$judges->GetActorResolver()->resolveJudge());
    ascCheck($ownerProfile['available']===false && $ownerProfile['first_name']==='Mary Jane','Judges owns the saved profile and preferences');
    $db->Execute('DELETE FROM '.AwardsJudgesContract::table('agreements').' WHERE judge_id=?',[$judge['judge_id']]);
    [, $unsigned] = as09Action('portal',['dashboard_tab'=>'profile']);
    $agreements = dashboardProfileForms($unsigned);
    ascCheck(isset($agreements['accept_terms']) && str_contains($unsigned,'/page/24'),'A judge can see and accept the supplied agreement in the sidebar');
    [$status,$signed] = $post('accept_terms',$agreements['accept_terms'],['agreement'=>'1']);
    ascCheck($status===200 && !isset(dashboardProfileForms($signed)['accept_terms']) &&
        $judges->GetJudgeService()->getCurrentJudgeContext()['terms_accepted']===true,'Owner records the one-time agreement through the dashboard');
    as09Manager();
    ascCheck(as09Action('portal',['dashboard_tab'=>'profile'])[0]===403,'Admin cannot use the judge-only tab');
    ascCheck(as09Action('update_dashboard_profile',['profile_operation'=>'save_profile'])[0]===403,'Admin cannot use the judge-only mutation');
});
echo 'Stage 10 integrated judge dashboard profile: '.$GLOBALS['aej_checks']." checks passed.\n";
