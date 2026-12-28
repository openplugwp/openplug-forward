// What only a browser can say: choosing a page while typing, the sentence that follows, the redirects tried at once.
// Called by test.mjs. It needs Chrome: its path is in CHROME, or the usual one of macOS. Without it, these are skipped.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { check, php, url } from './lib.mjs';

const CHROME = [process.env.CHROME, '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium'].find((p) => p && existsSync(p));
const PAGE = '/wp-admin/admin.php?page=openplug-forward';
const F = '\\OpenPlug\\Forward\\';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const KEYS = { Enter: [13, '\r'], Escape: [27], ArrowDown: [40], ArrowUp: [38], Tab: [9] };

export async function open(cookies) {
  const folder = mkdtempSync(join(tmpdir(), 'openplug-'));
  const chrome = spawn(CHROME, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${folder}`, '--no-first-run', '--window-size=1280,1000', `--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE ${new URL(url).hostname} , EXCLUDE 127.0.0.1`, 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
  const port = await new Promise((done, stop) => {
    let said = '';
    chrome.stderr.on('data', (data) => { said += data; const m = said.match(/DevTools listening on ws:\/\/[^:]+:(\d+)/); if (m) done(m[1]); });
    setTimeout(() => stop(new Error('Chrome does not start')), 20000).unref();
  });
  let target;
  for (let i = 0; i < 40 && !target; i++) { target = (await (await fetch(`http://127.0.0.1:${port}/json`, {})).json()).find((t) => t.type === 'page'); if (!target) await sleep(100); }
  const ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((done) => { ws.onopen = done; });
  let n = 0;
  const wait = {};
  const errors = [];
  const asked = [];
  const send = (method, params = {}) => new Promise((done) => { wait[++n] = done; ws.send(JSON.stringify({ id: n, method, params })); });
  ws.onmessage = ({ data }) => {
    const m = JSON.parse(data);
    if (m.id) wait[m.id]?.(m.result ?? m);
    else if (m.method === 'Runtime.exceptionThrown') errors.push(m.params.exceptionDetails.exception?.description ?? m.params.exceptionDetails.text);
    else if (m.method === 'Network.requestWillBeSent') asked.push(m.params.request.url);
  };
  const run = async (expression) => { const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true }); return r.exceptionDetails ? `ERROR ${r.exceptionDetails.exception?.description}` : r.result?.value; };
  const until = async (expression) => { for (let i = 0; i < 60; i++) { if (await run(expression) === true) return true; await sleep(150); } return false; };
  const go = async (path, ready = '#wpfooter') => { await send('Page.navigate', { url: url + path }); await sleep(300); const ok = await until(`document.readyState==='complete'&&!!document.querySelector(${JSON.stringify(ready)})`); await sleep(200); return ok; };
  const type = async (selector, text) => { await run(`(()=>{const f=document.querySelector(${JSON.stringify(selector)});f.focus();f.select();})()`); await send('Input.insertText', { text }); };
  const press = async (key) => { const [code, text] = KEYS[key]; const event = { key, code: key, windowsVirtualKeyCode: code }; await send('Input.dispatchKeyEvent', { type: text ? 'keyDown' : 'rawKeyDown', ...event, ...(text ? { text } : {}) }); await send('Input.dispatchKeyEvent', { type: 'keyUp', ...event }); await sleep(100); };
  for (const domain of ['Page', 'Runtime', 'Network']) await send(`${domain}.enable`);
  for (const [name, value] of Object.entries(cookies)) await send('Network.setCookie', { name, value, url });
  const close = async () => { ws.close(); chrome.kill(); await sleep(500); rmSync(folder, { recursive: true, force: true, maxRetries: 5 }); };
  return { send, run, until, go, type, press, errors, asked, close };
}

export async function browser(admin) {
  if (!CHROME) return console.log('  Chrome is not here: the checks in the browser are skipped');
  const [wine] = php(`global $wpdb;foreach(array('rules','missing') as $t)$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_$t");update_option('openplug_forward',array('_setup'=>'done'));
    $a=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Zebra wines','post_name'=>'zebra-wines'));wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Zebra <img src=x onerror="window.broken=1"> & co','post_name'=>'zebra-co')));return array($a);`);
  const b = await open(admin.cookies);
  const options = `[...document.querySelectorAll('#openplug-target ~ ul [role=option]')].map((e)=>e.textContent)`;
  const says = `document.querySelector('[data-openplug-forward-says]').textContent`;
  const told = `(document.querySelector('.openplug-forward-told')?.textContent??'')`;
  try {
    await b.go(`${PAGE}&add=1`, '#openplug-target[role=combobox]');
    check('browser: the first field is ready', await b.run(`document.activeElement.id`) === 'openplug-source');
    await b.type('#openplug-source', '/zebra-win');
    await b.press('Tab');
    check('browser: an empty field suggests by itself', await b.until(`${options}.some((t)=>t.includes('Zebra wines'))`), await b.run(options));
    await b.type('#openplug-target', 'zebra');
    check('browser: pages while typing', await b.until(`${options}.length===2`), await b.run(`JSON.stringify(${options})`));
    check('browser: a title is never code', await b.run('window.broken') === undefined);
    await sleep(900); // The answer to the last letter.
    await b.press('ArrowDown'); await b.press('ArrowDown'); await b.press('ArrowUp');
    check('browser: arrows, told to screen readers', await b.run(`(()=>{const f=document.activeElement;return f.id==='openplug-target'&&document.getElementById(f.getAttribute('aria-activedescendant'))?.getAttribute('aria-selected')==='true'&&f.getAttribute('aria-expanded')==='true'})()`) === true);
    for (let i = 0; i < 2 && !(await b.run(`document.querySelector('[aria-selected=true]')?.textContent??''`)).includes('Zebra wines'); i++) await b.press('ArrowDown');
    await b.press('Enter');
    check('browser: Enter takes the page and does not send the form', await b.run(`document.querySelector('#openplug-target').value+document.querySelector('[name=target_page]').value`) === `Zebra winesp${wine}` && await b.run('location.search').then((s) => s.includes('add=1')));
    check('browser: the sentence', await b.until(`${says}==='Who opens /zebra-win arrives at Zebra wines.'`), await b.run(says));
    await b.type('#openplug-source', '/zebra-co');
    check('browser: a page that would be hidden is told', await b.until(`${says}.includes('nobody sees it any more')`), await b.run(says));
    await b.type('#openplug-source', '/zebra-win');
    await b.type('#openplug-target', '/zebra-nothing');
    check('browser: an address where there is nothing is told', await b.until(`${says}.includes('There is no page at /zebra-nothing now')`), await b.run(says));
    await b.type('#openplug-target', '/zebra-wines/');
    check('browser: an address gets its name', await b.until(`${says}==='Who opens /zebra-win arrives at Zebra wines.'`), await b.run(says));
    await b.type('#openplug-target', 'https://example.com/x');
    await sleep(900);
    check('browser: another site is never contacted', !b.asked.some((a) => a.includes('example.com')) && await b.run(says) === 'Who opens /zebra-win arrives at https://example.com/x.', await b.run(says));
    await b.run(`(()=>{const c=document.querySelector('#openplug-code');c.closest('details').open=true;c.value='410';c.dispatchEvent(new Event('input',{bubbles:true}))})()`);
    check('browser: gone needs no page', await b.until(`document.querySelector('[data-openplug-forward-target]').hidden&&${says}.includes('gone')`), await b.run(says));
    await b.run(`(()=>{const c=document.querySelector('#openplug-code');c.value='301';c.dispatchEvent(new Event('input',{bubbles:true}))})()`);
    await b.type('#openplug-target', 'zebra wines');
    await b.until(`${options}.length===1`);
    await b.run(`document.querySelector('#openplug-target ~ ul [role=option]').click()`);
    await b.run(`document.querySelector('#submit').click()`);
    check('browser: saved, tried, and it says so', await b.until(`${told}.includes('Tried now: it works.')`), await b.run(told));
    check('browser: trying is not a visit', php(`global $wpdb;return array($wpdb->get_var("SELECT hits FROM {$wpdb->prefix}openplug_forward_rules WHERE source='/zebra-win'"),(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_forward_missing"));`).join() === '0,0');

    // Something else answers at the address: the redirect is saved but does not work, and it must be said.
    php(`file_put_contents(ABSPATH.'zebra-file.html','static');return 1;`);
    await b.go(`${PAGE}&add=1&source=%2Fzebra-file.html&target=%2Fzebra-wines%2F`, '#submit');
    await b.run(`document.querySelector('#submit').click()`);
    check('browser: a redirect that does not work is told', await b.until(`${told}.includes('visitors do not arrive there yet')`), await b.run(told));
    php(`unlink(ABSPATH.'zebra-file.html');return 1;`);
    await b.run(`document.querySelector('.openplug-forward-told .button-link').click()`);
    check('browser: and tried again', await b.until(`${told}.includes('Tried now: it works.')`), await b.run(told));
    php(`${F}save_rule(array('source'=>'/zebra-gone','code'=>410,'target'=>'','auto'=>2));return 1;`);

    // The page of an existing rule opens with the name, and is saved as it was.
    const id = php(`global $wpdb;return $wpdb->get_var("SELECT id FROM {$wpdb->prefix}openplug_forward_rules WHERE source='/zebra-win'");`);
    await b.go(`${PAGE}&edit=${id}`, '#openplug-target[role=combobox]');
    check('browser: a saved redirect opens with the name of the page', await b.run(`document.querySelector('#openplug-target').value`) === 'Zebra wines' && await b.run(`document.querySelector('.openplug details').open`) === false);
    await b.run(`document.querySelector('#submit').click()`);
    await b.until(`!!document.querySelector('.openplug-forward-told')`);
    check('browser: and is saved as it was', php(`global $wpdb;return $wpdb->get_row("SELECT source,target,code,auto,enabled FROM {$wpdb->prefix}openplug_forward_rules WHERE id=${id}",ARRAY_N);`).join() === '/zebra-win,/zebra-wines/,301,0,1', await b.run(told));

    // The same with a rule for a folder: Advanced is open.
    php(`${F}save_rule(array('source'=>'/zebra-old','target'=>'/zebra-new/*','kind'=>'prefix'));return 1;`);
    const folder = php(`global $wpdb;return $wpdb->get_var("SELECT id FROM {$wpdb->prefix}openplug_forward_rules WHERE kind='prefix'");`);
    await b.go(`${PAGE}&edit=${folder}`, '#openplug-target[role=combobox]');
    check('browser: Advanced is open for who uses it', await b.until(`document.querySelector('#openplug-kind').closest('details').open`) && await b.run(`document.querySelector('#openplug-target').value`) === '/zebra-new/*');

    // Every kind of redirect, opened and saved without touching anything, stays as it was.
    const every = php(`global $wpdb;foreach(array('Zebra twin','Zebra twin') as $t)wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>$t));$ids=array();
      foreach(array(array('/z1','/zebra-wines/','prefix'),array('/z2','/zebra-wines/*','prefix'),array('/z3','/zebra-wines/#prices','exact'),array('/z4','/zebra-wines/?lang=en&utm=1','exact'),array('/z5','/zebra-twin/','exact'),array('^/z6$','/zebra-wines/','regex'),array('^/z7/(.*)$','/zebra-wines/?q=$1','regex'),array('/z8',home_url('/zebra-wines'),'exact'),array('/z9','/','exact'),array('/z10','https://example.com/a?b=1#c','exact'),array('/z11','/?s=zebra','exact'),array('/z12','/no-page/caf%C3%A9','exact')) as $i=>$x){$id=0;${F}save_rule(array('source'=>$x[0],'target'=>$x[1],'kind'=>$x[2],'code'=>$i%2?302:301),0,$id);$ids[]=$id;}return $ids;`);
    const all = () => php(`global $wpdb;return $wpdb->get_results("SELECT id,source,target,kind,code,auto,enabled,lang FROM {$wpdb->prefix}openplug_forward_rules WHERE id>=${every[0]} ORDER BY id",ARRAY_A);`);
    const before = all();
    const shown = [];
    for (const one of every) {
      await b.go(`${PAGE}&edit=${one}`, '#openplug-target[role=combobox]');
      shown.push(await b.run(`document.querySelector('#openplug-target').value`));
      await b.run(`document.querySelector('#submit').click()`);
      check(`browser: ${before[every.indexOf(one)].source} is saved`, await b.until(`${told}.includes('Redirect saved')`), await b.run(`document.querySelector('.notice-error')?.textContent`));
    }
    const now = all();
    check('browser: saved without touching anything, every kind stays as it was', JSON.stringify(now) === JSON.stringify(before), JSON.stringify(now.filter((r, i) => JSON.stringify(r) !== JSON.stringify(before[i]))));
    check('browser: a name only where the address is that of the page', shown.join() === 'Zebra wines,/zebra-wines/*,/zebra-wines/#prices,/zebra-wines/?lang=en&utm=1,Zebra twin,/zebra-wines/,/zebra-wines/?q=$1,Zebra wines,Home page,https://example.com/a?b=1#c,/?s=zebra,/no-page/caf%C3%A9', shown.join());
    // With a mistake elsewhere in the form, the page is still the same one.
    await b.go(`${PAGE}&edit=${every[4]}`, '#openplug-target[role=combobox]');
    await b.type('#openplug-source', '/z1/x');
    await b.run(`(()=>{const k=document.querySelector('#openplug-kind');k.closest('details').open=true;k.value='prefix';document.querySelector('#openplug-source').value='/';document.querySelector('#submit').click()})()`);
    check('browser: a mistake in the old address', await b.until(`(document.querySelector('.notice-error')?.textContent??'').includes('whole site')`));
    await b.type('#openplug-source', '/z5');
    await b.run(`(()=>{document.querySelector('#openplug-kind').value='exact';document.querySelector('#submit').click()})()`);
    await b.until(`${told}.includes('Redirect saved')`);
    check('browser: corrected, it leads where it did', JSON.stringify(all()) === JSON.stringify(before), await b.run(`document.querySelector('.notice-error')?.textContent`));
    // A name typed for a folder is a page, never an address made of its letters.
    await b.go(`${PAGE}&edit=${every[1]}`, '#openplug-target[role=combobox]');
    await b.type('#openplug-target', 'Zebra nobody');
    await b.run(`document.querySelector('#submit').click()`);
    check('browser: a name that nobody has is refused for a folder too', await b.until(`(document.querySelector('.notice-error')?.textContent??'').includes('No published page is called')`) && JSON.stringify(all()) === JSON.stringify(before));

    // The first steps: a suggestion that was cleared does not come back.
    php(`foreach(array('Quagga menu'=>'quagga-menu','Quagga contacts'=>'quagga-contacts') as $t=>$n)wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>$t,'post_name'=>$n));update_option('openplug_forward',array('_setup'=>'where','_old'=>array('/quagga-menus'=>0,'/quagga-prices'=>0)));return 1;`);
    await b.go(PAGE, '#openplug-forward-where-0[role=combobox]');
    check('browser: suggested by name', await b.run(`document.querySelector('#openplug-forward-where-0').value`) === 'Quagga menu');
    await b.run(`(()=>{const f=document.querySelector('#openplug-forward-where-0');f.value='';f.dispatchEvent(new Event('input',{bubbles:true}))})()`);
    await b.type('#openplug-forward-where-1', 'Quagga pricelist');
    await b.run(`(()=>{window.before=1;document.querySelector('.openplug-step .button-primary').click()})()`);
    check('browser: the field to correct is ready', await b.until(`!window.before&&document.readyState==='complete'&&document.activeElement.id==='openplug-forward-where-1'&&document.activeElement.value==='Quagga pricelist'`), await b.run('document.activeElement.outerHTML'));
    check('browser: what was cleared stays cleared', await b.run(`document.querySelector('#openplug-forward-where-0').value`) === '');
    await b.type('#openplug-forward-where-1', 'Quagga contacts');
    await b.until(`document.querySelectorAll('#openplug-forward-where-1 ~ ul [role=option]').length===1`);
    await b.press('ArrowDown'); await b.press('Enter');
    await b.run(`document.querySelector('.openplug-step .button-primary').click()`);
    check('browser: only what was chosen', await b.until(`document.body.textContent.includes('Tried now: it works.')`) && php(`global $wpdb;return $wpdb->get_col("SELECT source FROM {$wpdb->prefix}openplug_forward_rules WHERE source LIKE '/quagga%'");`).join() === '/quagga-prices');

    // A site in a folder: the sentence says the whole address, and the try works.
    const root = php(`update_option('openplug_forward',array('_setup'=>'done'));$h=get_option('home');update_option('home',$h.'/shop');return $h;`);
    try {
      await b.go(`${PAGE}&add=1`, '#openplug-target[role=combobox]');
      await b.type('#openplug-source', '/zebra-folder');
      await b.type('#openplug-target', 'zebra wines');
      await b.until(`${options}.length===1`);
      await b.press('ArrowDown'); await b.press('Enter');
      check('browser: in a folder, the whole address', await b.until(`${says}==='Who opens /shop/zebra-folder arrives at Zebra wines.'`), await b.run(says));
      await b.type('#openplug-source', `${root}/zebra-folder`);
      check('browser: in a folder, one outside is told', await b.until(`${says}.includes('is outside this site, which starts at /shop/')`), await b.run(says));
      await b.type('#openplug-source', 'zebra-folder');
      await b.run(`document.querySelector('#submit').click()`);
      check('browser: in a folder, saved and tried', await b.until(`${told}.includes('/shop/zebra-folder')&&${told}.includes('Tried now: it works.')`), await b.run(told));
    } finally {
      php(`update_option('home','${root}');return 1;`);
    }

    // An empty list on a phone.
    await b.send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 1, mobile: true });
    await b.go(`${PAGE}&tab=missing&view=ignored`);
    check('browser: an empty list has room around its words, and nothing to select', await b.run(`(()=>{const c=getComputedStyle(document.querySelector('.no-items td'));return parseFloat(c.paddingLeft)>=12&&parseFloat(c.paddingTop)>=12&&[...document.querySelectorAll('.wp-list-table .check-column input')].every((e)=>getComputedStyle(e).visibility==='hidden')})()`) === true);
    await b.send('Emulation.clearDeviceMetricsOverride');

    // Deleted from the list of pages: the question works there, with the search.
    const gone = php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Zebra fair','post_name'=>'zebra-fair'));`);
    await b.go('/wp-admin/edit.php?post_type=page&s=zebra', '#the-list');
    await b.run(`document.querySelector('#post-${gone} .submitdelete').click()`);
    check('browser: asked in the list', await b.until(`!!document.querySelector('.openplug-forward-notice [role=combobox]')`));
    await b.run(`document.querySelector('.openplug-forward-notice [role=combobox]').focus()`);
    await b.type('.openplug-forward-notice [role=combobox]', 'zebra wines');
    await b.until(`document.querySelectorAll('.openplug-forward-notice [role=option]').length===1`);
    await b.press('ArrowDown'); await b.press('Enter');
    await b.run(`document.querySelector('.openplug-forward-notice button[value=page]').click()`);
    check('browser: answered, tried, and still in the list', await b.until(`${told}.includes('Zebra wines')&&${told}.includes('Tried now: it works.')&&location.pathname.endsWith('edit.php')`), await b.run(`${told}+location.href`));
    check('browser: no errors', b.errors.length === 0, b.errors.join(' | '));
  } finally {
    await b.close();
  }
}
