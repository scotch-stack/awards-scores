<?php
final class AwardsScoresTemplateService
{
    private $module;
    public function __construct(AwardsScores $module) { $this->module=$module; }
    public function ensure(): void {
        foreach (AwardsScores::TEMPLATE_FILES as $name=>$file) { $this->ensureType($name); }
    }
    private function ensureType(string $name): void {
        try { $type=\CmsLayoutTemplateType::load('AwardsScores::'.$name); }
        catch (\CmsDataNotFoundException $e) { $type=new \CmsLayoutTemplateType(); $type->set_originator('AwardsScores'); $type->set_name($name); }
        $type->set_dflt_flag(true); $type->set_lang_callback('AwardsScores::templateTypeLangCallback');
        $type->set_content_callback('AwardsScores::resetTemplateTypeDefaults'); $type->reset_content_to_factory(); $type->save();
        try { \CmsLayoutTemplate::load_dflt_by_type($type); }
        catch (\CmsDataNotFoundException $e) {
            $template=new \CmsLayoutTemplate(); $template->set_name(\CmsLayoutTemplate::generate_unique_name('Awards Scores '.$name));
            $template->set_owner(max(1,(int)get_userid(false))); $template->set_type($type);
            $template->set_content($type->get_dflt_contents()); $template->set_type_dflt(true); $template->save();
        }
    }
    public function load($name='',$kind= AwardsScores::NOTICE_TYPE) {
        if (!is_string($name)) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        if (!is_string($kind) || !isset(AwardsScores::TEMPLATE_FILES[$kind])) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        $type=\CmsLayoutTemplateType::load('AwardsScores::'.$kind);
        $template=$name==='' ? \CmsLayoutTemplate::load_dflt_by_type($type) : \CmsLayoutTemplate::load($name);
        if ((int)$template->get_type_id()!==(int)$type->get_id()) { throw new AwardsScoresJudgingValidationException('invalid_request'); }
        return $template;
    }
    /** Replace only exact recognised stock defaults. */
    public function upgradeSharedPresentation(): void {
        $hashes=['portal'=>['69ccc8ad81e469b4a4a2d367055e93ccd6cd122f4536c7091939f10354d6db5a',
            '9612e9395f4d2a786ea497e84019c28e52f8c69ff822cd57177782faade13ba2',
            '438df2ad67d8fb85d8e591d0de4cc21f899046d1a53c72eeb168de715972a66a',
            'af77193eec5efe339a872de34be40d428ee5a8e48b0e247eafda321e8fb66790',
            'c2c44943d0bbf79d204015737521da593b791dd9473cde1ae0ce05712108605f'],
            'entry'=>'81481c20d9ee8a0f3b980ce7c5bd4a8c60c0c4193c6e9ae531ada4973919d109',
            'scorecard'=>'f40cd716cac253c5abce669519356862475830336b06a40444f582f1d22e7395',
            'score entry'=>['ddf16aba103e3d125ed405ae93ad91ff3e2e59b5edf161b1c0292ec8ab26d492',
                'c3cda4bc748d782576ab099272c034517eabbf9714ceb0e597f58fe0c4340a86',
                '91a10b01303c6f0c2de7cc62c4f26ed95c9bd5cb799b0ce943ad8f5f2cc79b87']];
        foreach ($hashes as $kind=>$hash) {
            $template=$this->load('',$kind);
            if (!in_array(hash('sha256',trim(str_replace(["\r\n","\r"],"\n",(string)$template->get_content()))),(array)$hash,true)) { continue; }
            $content=file_get_contents($this->module->GetModulePath().'/templates/'.AwardsScores::TEMPLATE_FILES[$kind]);
            if (!is_string($content) || trim($content)==='') { throw new AwardsScoresJudgingDependencyException('dependency_unavailable'); }
            $template->set_content($content); $template->save();
        }
    }
    public function remove(): void {
        foreach (AwardsScores::TEMPLATE_FILES as $name=>$file) { $this->removeType($name); }
    }
    private function removeType(string $name): void {
        try { $type=\CmsLayoutTemplateType::load('AwardsScores::'.$name); }
        catch (\CmsDataNotFoundException $e) { return; }
        foreach ($type->get_template_list() ?: [] as $template) { $template->delete(); }
        $type->delete();
    }
}
