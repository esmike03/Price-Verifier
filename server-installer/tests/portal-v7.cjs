// Local integration test. Always uses a fresh, isolated copy of the portal.
const fs = require('node:fs');
const assert = require('node:assert/strict');
const {spawn} = require('node:child_process');
const {once} = require('node:events');
const path = require('node:path');
const {createHash,randomUUID} = require('node:crypto');
const net = require('node:net');
const {setTimeout: pause} = require('node:timers/promises');

const temp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'price-portal-'));
const root = path.join(temp,'portal');
fs.mkdirSync(root);
for (const file of ['index.php','lib','assets']) {
    fs.cpSync(path.join(__dirname,'../portal',file),path.join(root,file),{recursive:true});
}
const hash = data => createHash('sha256').update(data).digest('hex');
let php, log = '', cookie = '', csrf, url;
async function page(body) {
    const response = await fetch(url, {redirect:'manual',headers:{cookie},method:body?'POST':'GET',body});
    cookie = response.headers.get('set-cookie')?.split(';')[0] || cookie;
    if (response.status === 302) return page();
    assert.equal(response.status,200);
    const html = await response.text();
    assert.ok(!/Fatal error|<b>Warning|<b>Notice/.test(html));
    csrf = html.match(/name="csrf" value="([^"]+)"/)?.[1];
    assert.ok(csrf);
    return html;
}
const post = (action,extra={}) => page(new URLSearchParams({action,csrf,...extra}));
const get = async (query,opts) => (await fetch(url+'?'+query,opts)).json();
const manifest = since => get('catalog_manifest=1&since='+(since||''));
const poll = (serial,extra='',opts) => get('device_poll=1&every=2&serial='+serial+'&protocol=7'+extra,opts);
async function upload(csv,options={},name='fixture.csv') {
    const form = new FormData();
    for (const [key,value] of Object.entries({action:'upload',catalog_mode:'replace',slot:'catalog',csrf,...options})) form.set(key,value);
    form.set('upload[]', new Blob([csv],{type:'text/csv'}),name);
    return page(form);
}
async function test() {
    const server = net.createServer();
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    const port=server.address().port;
    server.close();
    await once(server,'close');
    url='http://127.0.0.1:'+port+'/index.php';
    php=spawn(process.env.PHP_BINARY||'php',['-d','session.save_path='+temp,'-d','display_errors=1',
        '-S','127.0.0.1:'+port,'-t',root],{windowsHide:true});
    php.stderr.on('data',s=>{log+=s;});
    for(let i=0;i<50;i++){
        try {await fetch(url);break;}catch {await pause(100);}
    }
    const password=randomUUID();
    await page();
    let html=await post('setup',{password,confirm:password});
    assert.ok(html.includes('id="tab-overview"'));
    assert.ok(html.includes('id="tab-settings"'));
    const pipe=fs.readFileSync(path.join(__dirname,'../../sample-data/pipe-no-header.txt'),'utf8');
    const mapping={catalog_format:'pipe_list',price_places:'2','positions[barcode]':'1',
        'positions[name]':'4','positions[price]':'5','positions[uom]':'6'};
    const sample = new FormData();
    for (const [k,v] of Object.entries({action:'catalog_preview',csrf,...mapping})) sample.set(k,v);
    sample.set('sample',new Blob([pipe]),'sample.txt');
    const preview=await (await fetch(url,{headers:{cookie},method:'POST',body:sample})).json();
    assert.equal(preview.rows[0].item.price,'192.01');
    assert.equal(preview.rows[1].item.name,'Tea | Lemon');
    assert.equal(preview.rows[1].item.price,'0.50');
    assert.equal(fs.existsSync(path.join(root,'catalog.csv')),false);
    await upload('\uFEFF'+pipe,mapping,'price.psv');
    const published=await manifest();
    assert.equal(published.count,3);
    assert.match(fs.readFileSync(path.join(root,'catalog.csv'),'utf8'),/400019020192,productname,PCS,,192\.01/);
    await upload(pipe,{...mapping,'positions[price]':'4'});
    await upload(pipe.replace('19201','192.01'),mapping);
    assert.equal((await manifest()).revision,published.revision);
    const file=path.join(temp,'items.dat');
    fs.writeFileSync(file,pipe);
    const probe=await (await fetch(url,{headers:{cookie},method:'POST',body:new URLSearchParams({
        csrf,action:'source_probe',op:'preview',kind:'file',file,file_layout:'pipe_list',
        'map[barcode]':'1','map[name]':'4','map[price]':'5',price_unit:'cent'
    })})).json();
    assert.equal(probe.ok,true,probe.message);
    assert.equal(probe.items.length,3);
    assert.equal(probe.items[0][4],'192.01');
    await upload('barcode|name|price\n00001|Name|200\n');
    assert.equal((await manifest()).count,1);
    console.log('PASS: headerless pipe upload, live preview, POS mapping and safe price conversion');
    const rows=Array.from({length:40},(_,i)=>'00'+i+',Product '+i+',10.00');
    const initial='barcode,name,price\n'+rows.join('\n')+'\n000,Duplicate,20.00\n099,Special,"10,50"\n';
    html=await upload(initial);
    assert.ok(html.includes('1 duplicates'),html.match(/notice-text[^>]*>(.*)</)?.[1]);
    const first=await manifest();
    assert.equal(first.count,41);
    const csv=fs.readFileSync(path.join(root,'catalog.csv'));
    assert.equal(hash(csv),first.revision);
    assert.ok(csv.toString().includes('10.50'));
    assert.ok(!csv.toString().includes('Duplicate'));
    await upload(initial+'090,Bad,12foo3\n');
    assert.equal((await manifest()).revision,first.revision);
    html=await post('manual_item',{barcode:'000',name:'Updated item',price:'12.99'});
    assert.ok(html.includes('Updated 000 at'));
    const second=await manifest(first.revision);
    assert.equal(second.delta.from,first.revision);
    const delta=await (await fetch(url+'?catalog_delta='+second.revision)).text();
    assert.equal(hash(delta),second.delta.sha256);
    assert.match(delta,/12.99,,upsert/);
    await post('delete_item',{barcode:'000'});
    const third=await manifest(second.revision);
    assert.equal(third.count,40);
    assert.equal((await manifest(first.revision)).delta,undefined);
    assert.match(await (await fetch(url+'?catalog_delta='+third.revision)).text(),/deactivate/);
    console.log('PASS: normalized CSV, bad replacement, verified change, removal and full fallback');

    const original = await poll('TEST-A');
    assert.equal(original.analytics,false);
    await poll('TEST-B');
    await post('request_sync',{scope:'items',target:'TEST-A'});
    await post('request_sync',{scope:'videos'});
    assert.equal((await poll('TEST-B')).request.scope,'videos');
    const job=(await poll('TEST-A')).request;
    assert.equal(job.scope,'items');
    assert.equal((await poll('TEST-A','&done='+job.id+'&ok=1')).request.scope,'videos');
    assert.equal((await get('device_poll=1&every=2&serial=TEST-OLD')).request.scope,'videos');
    console.log('PASS: individual, queued and legacy broadcast requests');

    // Watched folders: files dropped in a folder are published and mirrored.
    let drops = 0;
    const drop = (dir,name,data) => {
        const target=path.join(dir,name);
        fs.writeFileSync(target,data);
        // Past the settle time, as if copied a few minutes ago; each drop gets its own time.
        const old = new Date(Date.now()-600000+(++drops)*5000);
        fs.utimesSync(target,old,old);
        return target;
    };
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==','base64');
    const mp4 = Buffer.concat([Buffer.from([0,0,0,24]),Buffer.from('ftypisom'),Buffer.alloc(64)]);
    const media = () => fetch(url+'?media_manifest=1').then(r=>r.text());
    const shared = path.join(temp,'drop');
    fs.mkdirSync(shared);
    drop(shared,'photo.png',png);
    drop(shared,'000_123130_20.mp4',mp4);
    drop(shared,'products.psv',pipe);
    drop(shared,'notes.docx','ignored');
    html=await post('save_watch_folders',{watch_mode:'one',watch_folder:shared,watch_catalog_on:'1',watch_notify:'1',
        catalog_mode:'replace',...mapping});
    assert.ok(html.includes('Folders saved.'),html.match(/notice-text[^>]*>(.*)</)?.[1]);
    assert.equal((await manifest()).count,3);
    assert.match(fs.readFileSync(path.join(root,'catalog.csv'),'utf8'),/400019020192,productname,PCS,,192\.01/);
    let listed=await media();
    assert.match(listed,/^000_123130_20\.mp4,/m);
    const photo=listed.match(/^(\d{6}\.png),/m)?.[1];
    assert.ok(photo,listed);
    assert.equal(photo.slice(4,6),String(new Date().getFullYear()+1).slice(2),'an undated name plays for a year');
    assert.ok(html.includes('From <code class="wrap">'));
    html=await post('rename',{slot:'display_media',file:photo,new_name:'010140.png'});
    assert.ok(html.includes('comes from a watched folder'));
    html=await post('remove',{slot:'display_media',file:'000_123130_20.mp4'});
    assert.ok(html.includes('comes from a watched folder'));
    fs.unlinkSync(path.join(shared,'photo.png'));
    drop(shared,'products.psv',pipe.replace('19201','25000'));
    html=await post('watch_sync');
    listed=await media();
    assert.doesNotMatch(listed,new RegExp('^'+photo),'deleted from the folder, so unpublished');
    assert.equal(fs.existsSync(path.join(root,photo)),false);
    assert.match(fs.readFileSync(path.join(root,'catalog.csv'),'utf8'),/400019020192,productname,PCS,,250\.00/);
    fs.unlinkSync(path.join(shared,'products.psv'));
    await post('watch_sync');
    assert.equal((await manifest()).count,3,'a deleted catalog file never empties the catalog');
    // The scheduler tick reads the folders too.
    drop(shared,'banner-two.jpg',png);
    const {spawnSync}=require('node:child_process');
    const tick=spawnSync(process.env.PHP_BINARY||'php',[path.join(root,'index.php'),'--catalog-source-sync'],{cwd:root,encoding:'utf8'});
    assert.equal(tick.status,0,tick.stderr);
    assert.equal(fs.existsSync(path.join(root,'banner-two.jpg')),false);
    assert.equal((await media()).split('\n').filter(l=>/\.jpg,/.test(l)).length,1,'scheduler published the dropped JPG');
    // Separate folders: the video kind moves, so the old video stays as an ordinary upload.
    const photos=path.join(temp,'photos');
    fs.mkdirSync(photos);
    html=await post('save_watch_folders',{watch_mode:'separate',watch_images:photos,catalog_format:'headers',price_places:'0'});
    assert.ok(html.includes('Folders saved.'),html.match(/notice-text[^>]*>(.*)</)?.[1]);
    assert.match(await media(),/^000_123130_20\.mp4,/m);
    html=await post('rename',{slot:'display_media',file:'000_123130_20.mp4',new_name:'000_123130_25.mp4'});
    assert.ok(html.includes('renamed to 000_123130_25.mp4'));
    html=await post('save_watch_folders',{watch_mode:'one',watch_folder:root});
    assert.ok(html.includes('outside the portal folder'));
    html=await post('save_watch_folders',{watch_mode:'one',watch_folder:'relative\\folder'});
    assert.ok(html.includes('full folder path'));
    await post('save_watch_folders',{watch_mode:'off'});
    console.log('PASS: watched folders publish, mirror deletions, keep the catalog, run on the scheduler tick');

    await post('portal_settings',{store:'Test store',analytics:'on'});
    const batch={method:'POST',body:JSON.stringify({id:randomUUID(),rows:[['UNKNOWN-1',false,7]]})};
    assert.ok((await poll('TEST-A','',batch)).accepted);
    await poll('TEST-A','',batch);
    html=await page();
    assert.ok(html.includes('UNKNOWN-1</span><strong>7</strong>'));
    const username='readonly';
    await post('add_user',{username,role:'viewer',password});
    await post('add_user',{username:'promo.team',role:'marketing',password});
    await post('logout');
    html=await post('login',{username:'promo.team',password});
    assert.ok(html.includes('data-role="marketing"'));
    assert.ok(!html.includes('data-open-add-item') && !html.includes('save_catalog_columns') && !html.includes('id="item-modal"'));
    assert.ok(!html.includes('save_watch_folders') && !html.includes('id="tab-settings"'));
    html=await post('save_marquee',{marquee_text:'Weekend sale'});
    assert.ok(html.includes('Scrolling message saved.'));
    html=await post('save_design',{'manage[video_with_sidebar]':'1','value[video_with_sidebar]':'1'});
    assert.ok(html.includes('Design saved.'));
    assert.equal(JSON.parse(fs.readFileSync(path.join(root,'design.json'),'utf8')).video_with_sidebar,true);
    for (const [action,extra] of [['manual_item',{barcode:'001',name:'Test',price:'200'}],['request_sync',{scope:'items'}],
        ['save_watch_folders',{watch_mode:'off'}],['remove',{slot:'catalog'}],['add_user',{username:'x.y.z',role:'manager',password}]]) {
        html=await post(action,extra);
        assert.ok(html.includes('cannot perform this action'),action);
    }
    await post('logout');
    html=await post('login',{username,password});
    assert.ok(html.includes('data-role="viewer"'));
    assert.ok(!html.includes('id="tab-source"'));
    const before=(await manifest()).revision;
    html=await post('manual_item',{barcode:'001',name:'Test',price:'200'});
    assert.ok(html.includes('cannot perform this action'));
    assert.equal((await manifest()).revision,before);
    assert.doesNotMatch(log,/PHP (Fatal error|Warning|Notice|Parse error)/);
    console.log('PASS: opt-in scan counts, replay protection, role enforcement');
}
test().catch(e=>{
    console.error(e,log.split('\n').filter(line=>/Fatal|Warning|Notice|Parse error/.test(line)).slice(-6));
    process.exitCode=1;
}).finally(async()=>{
    if (php && php.exitCode===null) {
        const exited=once(php,'exit');
        php.kill();
        await exited;
    }
    // Only this test's freshly allocated directory is removed.
    fs.rmSync(temp,{recursive:true,force:true,maxRetries:3});
});
