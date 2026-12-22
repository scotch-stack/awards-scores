/* Actual score-autosave.js in headless Chrome with a controlled HTTP transport. */
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {spawn} = require('node:child_process');
const assert = require('node:assert/strict');

const script = fs.readFileSync(path.join(__dirname, '../js/score-autosave.js'), 'utf8');
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'as-score-browser-'));
let browserLog = '';
let socket;
let chrome;
let checks = 0;
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
const autosaveName = 'a'.repeat(32);
const html = `<!doctype html><base href="https://scores.example.test/">
<div data-awards-score-editor data-prefix="m1_" data-save-url="/autosave" data-saved="Saved" data-saving="Saving" data-adjusted="Adjusted to {max}"
 data-unsaved="Unsaved" data-failed="Save unavailable" data-reload="Card changed" data-invalid="Invalid"
 data-denied="Denied" data-discard="Discard {count}?" data-cancelled="Cancelled">
 <a href="/overview" id="back">Summary</a>
 <p data-score-status role="status">Save and Return</p><p data-score-recovery hidden>Open current</p>
 <p data-score-adjustment hidden></p>
 <div hidden data-score-token><input name="xt_csrf_name" value="${autosaveName}"><input name="xt_csrf_token" value="${autosaveName}"></div>
 <div data-score-form><form method="post" action="/manual">
  <input type="hidden" name="xt_csrf_name" value="manual-name"><input type="hidden" name="xt_csrf_token" value="manual-token">
  <input type="hidden" name="m1_edit_version" value="3"><input type="hidden" name="m1_card_id" value="4">
  <input type="hidden" name="m1_generation" value="7"><input type="hidden" name="m1_entry_id" value="21">
  <input type="hidden" name="m1_content_revision" value="9007199254740993">
  <div data-score-criterion><span data-score-marked hidden>Scored</span>
   <input id="mark" name="m1_marks[5]" type="number" min="0" max="35" data-score-mark="5">
  </div>
  <input id="other" name="m1_marks[6]" type="number" min="0" max="70" data-score-mark="6">
  <strong data-score-total data-awarded-wow="5">5</strong>
  <div data-score-feedback-block><h2 data-score-feedback-heading>Feedback</h2><textarea data-score-feedback name="m1_feedback">Saved feedback</textarea></div>
  <input name="m1_wow_points" type="number" min="1" max="10" value="7">
  <button id="save" type="submit" name="m1_intent" value="score" formnovalidate>Save and Return</button>
  <button id="wow" type="submit" name="m1_intent" value="wow">Award wow</button>
 </form></div>
</div>`;

function setupTransport() {
    window.state = {requests: [], submissions: [], wowSubmissions: [], navigations: [], prompts: [], version: 3, inFlight: 0, concurrent: 0};
    window.change = (id, value) => {
        const field = document.getElementById(id);
        field.value = value;
        field.dispatchEvent(new Event('input', {bubbles:true}));
        field.dispatchEvent(new Event('change', {bubbles:true}));
    };
    document.addEventListener('submit', event => {
        if (!event.defaultPrevented) {
            const fields = new FormData(event.target);
            state.submissions.push([event.submitter.value, fields.get('m1_edit_version'), fields.get('xt_csrf_token'), fields.get('m1_marks[5]')]);
            if (event.submitter.value === 'wow') state.wowSubmissions.push(fields.get('m1_wow_points'));
        }
        event.preventDefault();
    });
    document.addEventListener('click', event => {
        if (event.target.id !== 'back') return;
        state.navigations.push(event.defaultPrevented);
        event.preventDefault();
    });
    window.confirm = text => {
        state.prompts.push(text);
        return mode === 'confirm';
    };
    const timer = window.setTimeout.bind(window);
    window.setTimeout = (fn, ms) => timer(fn, ms === 15000 ? 150 : ms);
    const response = (status, data, mime='application/json') => ({
        status, ok: status < 300, headers: new Headers({'Content-Type':mime}), json: async () => data
    });
    window.fetch = async (url, options) => {
        const req = Object.fromEntries(options.body);
        const patch = JSON.parse(req.m1_score_patch);
        const token = 'b'.repeat(31) + (state.requests.length + 1);
        const csrf_fields = '<input name="xt_csrf_name" value="'+token+'"><input name="xt_csrf_token" value="'+token+'">';
        state.requests.push({req,patch});
        state.concurrent = Math.max(state.concurrent, ++state.inFlight);
        try {
            if (mode === 'timeout') await new Promise((resolve,reject) => options.signal.addEventListener('abort', () => reject(new Error('abort'))));
            await new Promise(resolve => timer(resolve,25));
            if (mode === 'html') return response(200, {}, 'text/html');
            if (mode === 'stale') return response(409, {contract_version:1, ok:false, code:'stale_version', csrf_fields});
            if ((mode === 'cancel' || mode === 'confirm') && !req.m1_discard_token) {
                return response(409, {contract_version:1,ok:false,code:'feedback_confirmation_required',discard_count:1,
                    discard_token:'c'.repeat(64),edit_version:req.m1_edit_version,generation:req.m1_generation,csrf_fields});
            }
            return response(200, {contract_version:1,ok:true,csrf_fields,generation:'7',
                edit_version:String(mode==='wrong-version' ? 77 : ++state.version),scored_entry_count:1,entry_count:1,
                wow_allocated:mode!=='await-wow',feedback_required_entry_ids:['confirm','await-wow','optional'].includes(mode) ? [] : [21],
                feedback_heading:mode==='rank' ? 'First place · 5 points' : (mode==='optional' ? 'Score · 5 points' : '')});
        } finally { state.inFlight--; }
    };
}

(async () => {
    try {
        chrome = spawn(process.env.AE_TEST_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
            '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
            '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'
        ], {stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true});
        chrome.stderr.on('data', chunk => { browserLog += chunk; });
        chrome.on('error', error => { browserLog += error.message; });
        const portFile = path.join(profile, 'DevToolsActivePort');
        for (let i=0; !fs.existsSync(portFile) && i<100; ++i) await delay(100);
        assert.ok(fs.existsSync(portFile), browserLog);
        const port = fs.readFileSync(portFile, 'utf8').split('\n')[0];
        const target = await (await fetch('http://127.0.0.1:'+port+'/json/new?about:blank', {method:'PUT'})).json();
        socket = new WebSocket(target.webSocketDebuggerUrl);
        await new Promise((resolve,reject) => { socket.onopen=resolve; socket.onerror=reject; });
        const pending = new Map();
        let sequence = 0;
        socket.onmessage = event => {
            const result = JSON.parse(event.data);
            if (!pending.has(result.id)) return;
            const [resolve,reject] = pending.get(result.id);
            pending.delete(result.id);
            if (result.error) reject(result.error);
            else resolve(result.result);
        };
        const send = (method,params={}) => new Promise((resolve,reject) => {
            pending.set(++sequence,[resolve,reject]);
            socket.send(JSON.stringify({id:sequence,method,params}));
        });
        const evaluate = async expression => {
            const result = await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
            if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
            return result.result.value;
        };
        const check = async (expression,expected,description) => {
            assert.deepEqual(await evaluate(expression),expected,description);
            checks++;
        };
        async function open(mode) {
            await evaluate(`document.open();document.write(${JSON.stringify(html)});document.close();`);
            await evaluate(`window.mode=${JSON.stringify(mode)};(${setupTransport})();`);
            await evaluate(script);
        }
        const status = "document.querySelector('[data-score-status]').textContent";
        const flush = "document.querySelector('[data-awards-score-editor]').awardsScoresDraft.flush()";
        await open('normal');
        await evaluate("change('mark','0');setTimeout(()=>change('other','35'),8);");
        await delay(180);
        await check('[state.concurrent,state.requests.length,...state.requests.map(r=>r.req.m1_edit_version)]',[1,2,'3','4'],'blur/change edits serialize against successive versions');
        await check("[state.requests[0].patch.marks[0].mark,state.requests[0].patch.marks[0].content_revision,state.requests[1].req.xt_csrf_token===state.requests[0].req.xt_csrf_token]",[0,'9007199254740993',false],'explicit zero, precise revision and token rotation survive transport');
        await check(status,'Saved','saved indicator waits for a version acknowledgement');
        await evaluate("change('mark','1');document.getElementById('wow').click()");
        await delay(180);
        await check('state.submissions',[['wow','6','manual-token','1']],'wow waits for the current mark to flush before native POST');
        await open('normal');
        await evaluate("change('mark','3');document.querySelector('[name=m1_wow_points]').value='';document.getElementById('wow').click()");
        await delay(180);
        await check('[state.submissions,state.wowSubmissions]',[[['wow','4','manual-token','3']],['']],
            'Award Wow Points submits the empty field after flushing the mark');
        await open('normal');
        await evaluate("change('mark','1');setTimeout(()=>{const other=document.getElementById('other');other.value='2';other.dispatchEvent(new Event('input',{bubbles:true}));},8)");
        await delay(120);
        await check(`[state.requests.length,${status}]`,[1,'Unsaved'],'typing in another field while a patch is in flight waits for blur/change');
        await evaluate("document.getElementById('other').dispatchEvent(new Event('focusout',{bubbles:true}));");
        await delay(90);
        await check('state.requests[1].patch.marks[0].mark',2,'focusout enqueues the completed edit');

        await open('normal');
        await evaluate("document.getElementById('mark').focus()");
        await send('Input.insertText',{text:'02'});
        await evaluate("document.getElementById('mark').blur()");
        await evaluate(flush);
        await check(`[document.getElementById('mark').value,state.requests[0].patch.marks[0].mark,${status}]`,
            ['2',2,'Saved'],'a leading zero disappears on blur and autosave persists the whole mark');
        await evaluate("change('mark','000')");
        await evaluate(flush);
        await check("[document.getElementById('mark').value,state.requests[1].patch.marks[0].mark]",
            ['0',0],'all-zero input remains an explicit zero');
        await evaluate("document.getElementById('mark').value='003';document.getElementById('save').click()");
        await delay(80);
        await check('state.submissions',[['score','5','manual-token','3']],'Save and Return strips leading zeros before an unblurred form submits');

        await open('normal');
        await evaluate("document.getElementById('mark').max='10';change('mark','0012')");
        await evaluate(flush);
        await check("[document.getElementById('mark').value,state.requests[0].patch.marks[0].mark,document.querySelector('[data-score-adjustment]').textContent]",
            ['10',10,'Adjusted to 10'],'over-limit whole mark with leading zeros is visibly capped before autosave');
        await evaluate("document.getElementById('mark').value='13';document.getElementById('save').click()");
        await delay(80);
        await check('state.submissions',[['score','4','manual-token','10']],'Save and Return caps an unblurred mark before the normal POST');

        await open('await-wow');
        await evaluate("change('mark','0')");
        await evaluate(flush);
        await check(`[document.querySelector('[data-score-feedback-block]').hidden,
            document.querySelector('[data-score-feedback]').disabled,document.querySelector('[data-score-feedback]').value]`,
            [true,true,'Saved feedback'],'fully scored without wow hides feedback without clearing saved text');

        await open('optional');
        await evaluate("document.querySelector('[data-score-feedback-block]').hidden=true;document.querySelector('[data-score-feedback]').disabled=true;change('mark','0')");
        await evaluate(flush);
        await check("[document.querySelector('[data-score-feedback-block]').hidden,document.querySelector('[data-score-feedback-heading]').textContent,document.querySelector('[data-score-feedback]').value]",
            [false,'Score · 5 points','Saved feedback'],'completed scoring enables optional feedback and keeps the comment');

        await open('rank');
        await evaluate("document.querySelector('[data-score-feedback-block]').hidden=true;document.querySelector('[data-score-feedback]').disabled=true;change('mark','0')");
        await evaluate(flush);
        await check(`[document.querySelector('[data-score-total]').textContent,
            document.querySelector('[data-score-criterion]').classList.contains('purpleTintBack'),
            document.querySelector('[data-score-marked]').hidden,document.querySelector('[data-score-feedback-block]').hidden,
            document.querySelector('[data-score-feedback-heading]').textContent,state.requests[0].req.m1_entry_id]`,
            ['5',true,false,false,'First place · 5 points','21'],'zero is scored and the last save opens feedback with the server place');
        await evaluate("const box = document.querySelector('[data-score-feedback]');box.value='Detailed feedback';box.dispatchEvent(new Event('input',{bubbles:true}));box.dispatchEvent(new Event('focusout',{bubbles:true}));");
        await evaluate(flush);
        await check('state.requests[1].patch.feedback[0].text','Detailed feedback','the moved feedback control still autosaves');
        await evaluate("change('other','12');change('mark','')");
        await evaluate(flush);
        await check(`[document.querySelector('[data-score-total]').textContent,
            document.querySelector('[data-score-criterion]').classList.contains('purpleTintBack'),
            document.querySelector('[data-score-marked]').hidden]`,['17',false,true],'clearing a mark removes the highlight while the total includes awarded wow');

        for (const mode of ['stale','html','wrong-version','timeout']) {
            await open(mode);
            await evaluate("change('mark','17');document.getElementById('back').click();");
            await delay(220);
            await check(`[${status},document.getElementById('mark').value,state.navigations,state.requests.length]`,
                [mode==='stale'?'Card changed':'Save unavailable','17',[true],1],mode+' blocks navigation and retains input');
            await evaluate("change('mark','16');document.getElementById('wow').click();");
            await delay(80);
            await check('[state.requests.length,state.submissions.length]',[1,0],mode+' does not silently replay or allow wow');
            await evaluate("document.getElementById('save').click();");
            await delay(80);
            await check('state.submissions',[['score','3','manual-token','16']],mode+' preserves independent manual fallback and original version');
        }
        await open('cancel');
        await evaluate("change('mark','15');setTimeout(()=>document.getElementById('mark').dispatchEvent(new Event('focusout',{bubbles:true})),8)");
        await evaluate(flush);
        await check(`[state.prompts,state.requests.length,${status},document.getElementById('mark').value]`,
            [['Discard 1?'],1,'Cancelled','15'],'cancel keeps the unsaved input visible and sends no confirmation');
        await evaluate(flush);
        await check('state.requests.length',1,'a repeated blur does not replay a cancelled patch');
        await open('cancel');
        await evaluate("change('mark','15');document.getElementById('save').click()");
        await delay(90);
        await check('[state.submissions.length,document.getElementById("mark").value]',[0,'15'],'a cancelled warning prevents Save and Return from leaving the entry');
        await open('confirm');
        await evaluate("change('mark','15')");
        await evaluate(flush);
        await check("[state.requests.length,state.requests[0].req.m1_score_patch===state.requests[1].req.m1_score_patch,state.requests[1].req.m1_discard_token.length,document.querySelector('[data-score-feedback]').disabled]",
            [2,true,64,false],'legacy confirmation transport resends the exact patch and keeps ranked feedback available');
        console.log(`Stage 10 Chromium autosave: ${checks} checks passed.`);
    } finally {
        if (socket) socket.close();
        if (chrome) chrome.kill();
        await delay(500);
        if (path.dirname(path.resolve(profile)) !== path.resolve(os.tmpdir()) || !path.basename(profile).startsWith('as-score-browser-')) {
            throw new Error('Temporary browser profile escaped its intended directory.');
        }
        fs.rmSync(profile,{recursive:true,force:true,maxRetries:5,retryDelay:200});
    }
})().catch(error => { console.error(error); process.exitCode=1; });
