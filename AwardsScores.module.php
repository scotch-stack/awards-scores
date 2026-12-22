<?php
if (!defined('CMS_VERSION')) { exit; }

/** Category invitations, private draft scoring and authorised judging reads. */
final class AwardsScores extends \CMSMSExt\XTModule
{
    public const MANAGE_PERMISSION = 'Manage Awards Scores';
    public const NOTICE_TYPE = 'foundation notice';
    public const TEMPLATE_FILES = ['foundation notice'=>'foundation_notice.tpl','portal'=>'portal.tpl','entry'=>'entry.tpl',
        'scorecard'=>'scorecard.tpl','score entry'=>'score_entry.tpl'];
    private $services = [];
    public function GetName() { return 'AwardsScores'; }
    public function GetFriendlyName() { return $this->Lang('friendlyname'); }
    public function GetVersion() { return '0.3.11'; }
    public function GetAuthor() { return 'John Scotcher - Pearson Treehouse Web Development'; }
    public function GetAuthorEmail() { return 'scotch@pearsontreehouse.co.uk'; }
    public function MinimumCMSVersion() { return '2.2.16'; }
    public function GetMinimumPhpVersion() { return '7.4.0'; }
    public function GetDependencies() {
        return ['CMSMSExt'=>'1.5.4','MAMS'=>'1.2.2','Regions'=>'0.10.4',
            'AwardsEvents'=>'1.12.2','AwardsEntries'=>'0.24.3','AwardsJudges'=>'0.4.1'];
    }
    public function HasAdmin() { return true; }
    public function IsPluginModule() { return true; }
    public function LazyLoadAdmin() { return true; }
    public function LazyLoadFrontend() { return true; }
    public function HandlesEvents() { return true; }
    public function GetAdminSection() { return 'ecommerce'; }
    public function GetAdminDescription() { return $this->Lang('moddescription'); }
    public function VisibleToAdminUser() { return $this->CheckPermission(self::MANAGE_PERMISSION); }
    public function GetHelp() { return '<p>'.$this->Lang('stage09_help').'</p><p>'.$this->Lang('stage10_help').'</p>'; }
    public function GetChangeLog() { return '<p>0.3.11: Enable feedback for all ranked entrants and identify the top three scores.</p><p>0.3.10: Identify eligible entries with saved feedback in the category list.</p><p>0.3.9: Clear a wow award by submitting the recipient’s Award Wow Points box empty.</p><p>0.3.8: Open category feedback once every entry is fully scored and wow points have been awarded.</p><p>0.3.7: Current Head Judges retain read-only entry and evidence access when they have a category conflict.</p><p>0.3.6: Category entrant buttons reflect incomplete scoring, feedback due and completed scores.</p><p>0.3.5: Full-width feedback with place and score, a running total and scored question highlights.</p><p>0.3.4: Remove leading zeros from marks before autosave and manual save.</p><p>0.3.3: Show completed totals and highlight the wow points recipient on the judge’s category list.</p><p>0.3.2: Scoring guidance, mark limits in the editor, a separate wow card and Save and Return.</p><p>0.3.1: Personalised judge dashboard, inline self-profile, per-category progress and direct entrant scoring.</p><p>0.3.0: Private draft marks, wow points, feedback, autosave and live Entry roster coordination.</p><p>0.2.5: Discover current Head appointments through Events and display automatic per-Event Head navigation on the shared portal.</p><p>0.2.4: Move conflict reporting to the assigned category entrant-list header using an Entries-owned optional action area.</p><p>0.2.3: Use Entries-owned shared read-only category, profile, answer and evidence presentation; preserve assignments and navigation.</p><p>0.2.2: Bound structural readiness checks across the four judging owners; preserve live access/privacy and improve populated category reads.</p><p>0.2.1: Show conflict-of-interest reporting only for accepted categories after entries close; clarify form wording and enforce the same timing on submission.</p><p>0.2.0: Category invitations, initial conflicts, bound Entry/Head access and public participation.</p><p>0.1.0: Foundation, relational schema and safe owner-provider seams.</p>'; }
    public function UninstallPreMessage() { return $this->Lang('uninstall_notice'); }
    public function InitializeFrontend() {
        parent::InitializeFrontend(); $this->RegisterModulePlugin(); $this->RestrictUnknownParams();
        $this->SetParameterType('template',CLEAN_STRING);
        $this->SetParameterType('dashboard_tab',CLEAN_STRING);
        foreach (['portal_page_id','judges_page_id','event_id','category_id','entry_id','judge_id','assignment_id','operation_id','reason',
            'card_id','edit_version','generation','content_revision','score_patch','marks','feedback','wow_points','discard_token','intent',
            'profile_operation','first_name','last_name','company_name','biography','website_url','second_website_url','linkedin_url',
            'available','cross_region','agreement'] as $name) {
            $this->SetParameterType($name,CLEAN_NONE);
        }
    }
    public function DoAction($name,$id,$params,$returnid='') {
        header('Cache-Control: no-store');
        if (!in_array($name,['default','defaultadmin','save_settings','portal','manage','head','category','entry','invite','accept','decline','withdraw','conflict',
            'scorecard','score_entry','save_scores','autosave_scores','update_dashboard_profile'],true)) {
            http_response_code(404); echo '<!-- Awards Scores action unavailable. -->'; return;
        }
        // Establish XT template context, but never inherit an unreviewed route.
        $this->set_action_id($id); $this->set_action_name($name);
        if (in_array($name,['scorecard','score_entry','save_scores','autosave_scores'],true)) {
            $this->service('scoring_controller',AwardsScoresScoringController::class)->run($name,$id,$params,$returnid);
            return;
        }
        $this->GetController()->run($name,$id,$params,$returnid);
    }
    public function IsAdminModuleRequest(): bool {
        if (empty($GLOBALS['CMS_ADMIN_PAGE'])) { return false; }
        $entry=realpath(cmsms()->GetConfig()['admin_path'].'/moduleinterface.php');
        if (!$entry) { return false; }
        $paths=get_included_files(); $paths[]=$_SERVER['SCRIPT_FILENAME'] ?? '';
        foreach ($paths as $path) {
            $path=realpath($path);
            if ($path && (DIRECTORY_SEPARATOR==='\\' ? strcasecmp($entry,$path)===0 : $entry===$path)) { return true; }
        }
        return false;
    }
    private function service(string $key,string $class) {
        if (!isset($this->services[$key])) { $this->services[$key]=new $class($this); }
        return $this->services[$key];
    }
    public function GetJudgingService() { return $this->service('judging',AwardsScoresJudgingService::class); }
    public function GetJudgingAccessProvider() { return $this->service('access',AwardsScoresJudgingAccessProvider::class); }
    public function GetJudgingParticipantProvider() { return $this->service('participants',AwardsScoresJudgingParticipantProvider::class); }
    public function GetParticipationProvider() { return $this->service('participation',AwardsScoresParticipationProvider::class); }
    public function GetDependenciesGateway() { return $this->service('dependencies',AwardsScoresDependencies::class); }
    public function GetActorResolver() { return $this->service('actors',AwardsScoresActorResolver::class); }
    public function GetTransactionCoordinator() { return $this->service('transactions',AwardsScoresTransactionCoordinator::class); }
    public function GetSettingsService() { return $this->service('settings',AwardsScoresSettingsService::class); }
    public function GetTemplateService() { return $this->service('templates',AwardsScoresTemplateService::class); }
    public function GetController() { return $this->service('controller',AwardsScoresController::class); }
    public function GetAuthorizationService() { return $this->service('authorization',AwardsScoresAuthorizationService::class); }
    public function GetInvitationService() { return $this->service('invitations',AwardsScoresInvitationService::class); }
    public function GetPortalService() { return $this->service('portal',AwardsScoresPortalService::class); }
    public function GetScoringService() { return $this->service('scoring',AwardsScoresScoringService::class); }
    public function RegisterProviders(): void {
        $this->AddEventHandler('AwardsEntries','JudgingAccessProviderRequested');
        $this->AddEventHandler('AwardsEntries','JudgingParticipantProviderRequested');
        $this->AddEventHandler('AwardsJudges','ParticipationProviderRequested');
    }
    public static function templateTypeLangCallback($name) { return 'Awards Scores '.$name; }
    public static function resetTemplateTypeDefaults($type) {
        if ($type->get_originator()!=='AwardsScores' || !isset(self::TEMPLATE_FILES[$type->get_name()])) {
            throw new AwardsScoresJudgingValidationException('invalid_request');
        }
        return file_get_contents(__DIR__.'/templates/'.self::TEMPLATE_FILES[$type->get_name()]);
    }
}
