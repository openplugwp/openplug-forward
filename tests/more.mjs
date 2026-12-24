// Pages by name, suggestions, deleted pages, robots apart, languages. Called by test.mjs.
import { Browser, check, form, php, url, wp } from './lib.mjs';

const SAFARI = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';
const F = '\\OpenPlug\\Forward\\';
/** One of our admin files is not loaded from the command line. */
const inside = (code) => php(`foreach(array('pages','undo','form','lists','transfer','setup','admin') as $f)require_once WP_PLUGIN_DIR.'/openplug-forward/includes/'.$f.'.php';${code}`);
const page = (title, more = '') => php(`return wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>'publish','post_title'=>'${title}'${more ? `,${more}` : ''})));`);
const rows = (where = '1=1') => php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_forward_rules WHERE ${where} ORDER BY id",ARRAY_A);`);
const lost = (where = '1=1') => php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_forward_missing WHERE ${where} ORDER BY id",ARRAY_A);`);
const empty = () => php(`global $wpdb;foreach(array('rules','missing') as $t)$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_$t");delete_option('openplug_forward_deleted');return 1;`);
const decode = (address) => address.replace(/&(?:#0?38|amp);/g, '&').replaceAll('%5B', '[').replaceAll('%5D', ']');

export async function more({ admin, guest, PAGE, goes, add }) {
  const post = async (action, fields, where = PAGE) => admin.follow(await admin.post('/wp-admin/admin-post.php', [...form((await admin.open(where)).text, action).filter(([k]) => !(k in fields)), ...Object.entries(fields)]));
  empty();

  // Who updates finds what there was, in the same state.
  php(`global $wpdb;$r=$wpdb->prefix.'openplug_forward_rules';$m=$wpdb->prefix.'openplug_forward_missing';$wpdb->query("ALTER TABLE $r DROP COLUMN lang");$wpdb->query("ALTER TABLE $m DROP COLUMN people, DROP COLUMN engine, DROP COLUMN ignored");
    $wpdb->insert($r,array('source'=>'/before','target'=>'/after/','code'=>302,'hits'=>7));$wpdb->insert($r,array('source'=>'/before-off','target'=>'/x','enabled'=>0));$wpdb->insert($r,array('source'=>'/before-auto','target'=>'/after/','auto'=>1));
    foreach(array('/old-guide'=>9,'/.git/config'=>50,'/wp-content/plugins/x/shell.php'=>3) as $u=>$h)$wpdb->insert($m,array('hash'=>md5($u),'url'=>$u,'hits'=>$h,'last_hit'=>gmdate('Y-m-d H:i:s')));
    update_option('openplug_forward',array('days'=>90,'code'=>'308'));update_option('openplug_forward_db','1.0.2');return 1;`);
  await guest.open('/');
  const kept = rows();
  check('update: the redirects are as they were', kept.length === 3 && kept[0].target === '/after/' && kept[0].code === '302' && kept[0].hits === '7' && kept[1].enabled === '0' && kept[2].auto === '1' && kept.every((r) => r.lang === '0'), JSON.stringify(kept));
  await goes('update: they work', '/before', 302, '/after/');
  await goes('update: what is off stays off', '/before-off', 404);
  check('update: the list keeps people in sight and attacks apart', JSON.stringify(lost().map((r) => [r.url, r.hits, r.people]).slice(0, 3)) === JSON.stringify([['/old-guide', '9', '9'], ['/.git/config', '50', '0'], ['/wp-content/plugins/x/shell.php', '3', '0']]), JSON.stringify(lost()));
  check('update: settings kept, no first steps', php(`$o=get_option('openplug_forward');return array($o['days'],$o['code'],isset($o['_setup']));`).join() === '90,308,false' && !(await admin.open(PAGE)).text.includes('openplug-setup'));
  php(`delete_option('openplug_forward');return 1;`);

  // The page by its name.
  empty();
  const menu = page('The menu of the cellar', `'post_name'=>'cellar-menu'`);
  page('Wine & <em>food</em>', `'post_name'=>'wine-food'`);
  page('Twin'); page('Twin');
  php(`wp_insert_post(array('post_type'=>'page','post_status'=>'draft','post_title'=>'The menu not ready'));return 1;`);
  const script = (await admin.open(PAGE)).text;
  const nonce = script.match(/openplugForward = \{[^\n]*?"nonce":"(\w+)"/)?.[1];
  const find = async (words, address = '', who = admin, sign = nonce) => { const r = await who.post('/wp-admin/admin-ajax.php', { action: 'openplug_forward_pages', _ajax_nonce: sign, words, address }); try { return JSON.parse(r.text); } catch { return r.status; } };
  const found = await find('menu');
  check('search: by a word of the title, published only', found.data.pages.some((p) => p.mark === `p${menu}` && p.name === 'The menu of the cellar' && p.path === '/cellar-menu/' && p.kind === 'Page') && !JSON.stringify(found).includes('not ready'), JSON.stringify(found));
  check('search: titles without HTML', (await find('Wine &')).data.pages[0]?.name === 'Wine & food', JSON.stringify(await find('Wine &')));
  check('search: % and _ are letters', (await find('%_%')).data.pages.length === 0);
  check('search: the home page and an address', (await find('home')).data.pages[0]?.mark === 'home' && (await find('/cellar-menu')).data.name === 'The menu of the cellar');
  check('search: not for strangers', [0, 400, 403].includes(await find('menu', '', guest)) || (await find('menu', '', guest)) !== found);
  check('search: not without a nonce', (await find('menu', '', admin, 'x')) === 403 || (await find('menu', '', admin, 'x')) === -1);
  let text = (await add({ source: '/old-menu', target: 'whatever', target_page: `p${menu}` })).text;
  check('form: the page chosen is saved, and the sentence says it', rows(`source='/old-menu'`)[0]?.target === '/cellar-menu/' && /Who opens <code>\/old-menu<\/code> arrives at <strong>The menu of the cellar<\/strong>/.test(text) && text.includes('data-openplug-forward-try="/old-menu"'), text.match(/openplug-forward-told[\s\S]{0,400}/)?.[0]);
  await goes('form: and works', '/old-menu/', 301, '/cellar-menu/');
  await add({ source: '/by-name', target: 'the MENU of the cellar' });
  await goes('form: a name written in full works without JavaScript', '/by-name', 301, '/cellar-menu/');
  text = (await add({ source: '/nobody', target: 'A page nobody made' })).text;
  check('form: a name nobody has is told, and typed text stays', text.includes('No published page is called “A page nobody made”') && text.includes('value="A page nobody made"') && rows(`source='/nobody'`).length === 0);
  check('form: two with the same name', (await add({ source: '/nobody', target: 'twin' })).text.includes('More than one page is called'));
  text = (await add({ source: '/x<script>alert(1)</script>', target: '"><script>alert(2)</script>' })).text;
  check('form: nothing typed becomes code', !/<script>alert/.test(text));
  await add({ source: '/older-menu', target: '/old-menu' });
  check('form: no chains', rows(`source='/older-menu'`)[0]?.target === '/cellar-menu/');
  text = (await admin.open(`${PAGE}&edit=${rows(`source='/old-menu'`)[0].id}`)).text;
  check('form: opens with the address, for who has no JavaScript', /id="openplug-target"[^>]*value="\/cellar-menu\/"/.test(text) && text.includes('data-name="The menu of the cellar"'), text.match(/<input[^>]*openplug-target"[^>]*>/)?.[0]);
  check('list: the name of the page', /<strong>The menu of the cellar<\/strong><br><span class="openplug-forward-path">\/cellar-menu\//.test((await admin.open(PAGE)).text));
  check('list: what a stranger could write is escaped', !(await admin.open(`${PAGE}&add=1&source=${encodeURIComponent('"><img src=x onerror=1>')}&target=${encodeURIComponent('"><img src=x>')}&target_page=p1`)).text.includes('<img src=x'));

  // Trying a redirect is not a visit.
  const before = rows(`source='/old-menu'`)[0].hits;
  await guest.open('/old-menu', { headers: { 'x-openplug-trial': '1' } });
  await guest.open('/nothing-of-ours-here', { headers: { 'x-openplug-trial': '1' } });
  check('a trial is not counted', rows(`source='/old-menu'`)[0].hits === before && lost(`url LIKE '/nothing-of-ours%'`).length === 0);

  // Robots, attacks, people.
  empty();
  const ask = (agent, address, headers = {}) => new Browser({ 'user-agent': agent }).open(address, { headers });
  await ask('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', '/seen-by-google');
  await ask('Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', '/seen-by-a-robot');
  await ask('python-requests/2.32', '/seen-by-a-program');
  await ask(SAFARI, '/seen-by-people');
  await ask('Mozilla/5.0 (Linux; Android 13; CUBOT X70) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36', '/seen-by-a-phone');
  await ask('Mozilla/5.0 (compatible; SiteCheck/1; index)', '/linked-from-here', { referer: `${url}/cellar-menu/` });
  await ask('Mozilla/5.0 (compatible; AhrefsBot/7.0)', '/seen-by-people');
  for (const address of ['/.env.old', '/wp-login-old/../../etc/passwd', '/phpmyadmin/', '/wp-content/plugins/none/', '/?author=1&x', '/vendor/phpunit/src/']) await ask(SAFARI, address);
  const seen = Object.fromEntries(lost().map((r) => [r.url, `${r.people}/${r.hits}/${r.engine}`]));
  check('robots are told from people', seen['/seen-by-google'] === '0/1/1' && seen['/seen-by-a-robot'] === '0/1/0' && seen['/seen-by-a-program'] === '0/1/0' && seen['/seen-by-people'] === '1/2/0' && seen['/seen-by-a-phone'] === '1/1/0', JSON.stringify(seen));
  check('a link in a page of ours matters, whoever finds it', seen['/linked-from-here'] === '1/1/0', JSON.stringify(seen));
  check('attacks never look like people', Object.entries(seen).filter(([k]) => /phpmyadmin|plugins\/none|phpunit|etc|env/.test(k)).every(([, v]) => v.startsWith('0/')) && '/phpmyadmin' in seen, JSON.stringify(seen));
  check('who asked is not written down', !JSON.stringify(lost()).includes('Safari') && !JSON.stringify(lost()).includes('AhrefsBot'));
  text = (await admin.open(`${PAGE}&tab=missing`)).text;
  check('the list shows people', text.includes('>/seen-by-people<') && text.includes('>/seen-by-a-phone<') && !text.includes('>/seen-by-a-robot<') && !text.includes('phpmyadmin'));
  check('and the page to correct', text.includes('The menu of the cellar</a>') && text.includes(`post=${menu}`) && text.includes('Correct the link'));
  text = (await admin.open(`${PAGE}&tab=missing&view=robots`)).text;
  check('robots are in their own view, search engines marked', text.includes('>/seen-by-a-robot<') && /\/seen-by-google<\/strong> <span class="openplug-tag">Search engine/.test(text) && !text.includes('>/seen-by-people<'));

  check('for an attack nothing is proposed', !/class="button button-small"[^>]*>Choose a page/.test(text.slice(text.indexOf('>/phpmyadmin<'), text.indexOf('</tr>', text.indexOf('>/phpmyadmin<')))));

  // Ignored for good.
  text = (await admin.open(`${PAGE}&tab=missing`)).text;
  const id = lost(`url='/seen-by-a-phone'`)[0].id;
  text = (await admin.follow(await admin.open(decode(text.match(new RegExp(`href="([^"]*action=ignore[^"]*item=${id}&[^"]*)"`))[1])))).text;
  check('ignore: done and told', text.includes('1 address ignored') && !text.includes('>/seen-by-a-phone<'));
  await ask(SAFARI, '/seen-by-a-phone');
  php(`global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}openplug_forward_missing SET last_hit='2020-01-01 00:00:00'");${F}prune();return 1;`);
  check('ignore: neither a visit nor the nightly cleaning brings it back', lost().map((r) => r.url).join() === '/seen-by-a-phone' && lost()[0].ignored === '1');
  text = (await admin.follow(await admin.open(decode(text.match(/href="([^"]*action=restore[^"]*)"/)[1])))).text;
  check('ignore: undone', text.includes('is in the list again') && lost()[0].ignored === '0');

  // A flood: robots go first.
  check('a flood of robots does not push people out', php(`global $wpdb;$t="{$wpdb->prefix}openplug_forward_missing";$v=[];for($i=0;$i<5600;$i++)$v[]="('".md5("r$i")."','/r$i','',9,0,'".gmdate('Y-m-d H:i:s')."')";$wpdb->query("INSERT INTO $t (hash,url,referrer,hits,people,last_hit) VALUES ".implode(',',$v));$wpdb->query("INSERT INTO $t (hash,url,hits,people,last_hit) VALUES ('".md5('/one-person')."','/one-person',1,1,'".gmdate('Y-m-d H:i:s')."')");${F}prune();return array((int)$wpdb->get_var("SELECT COUNT(*) FROM $t"),(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE url='/one-person'"));`).join() === '5000,1');

  // Suggestions.
  empty();
  const wines = page('Our wines', `'post_name'=>'our-wines'`);
  page('Contacts', `'post_name'=>'contacts'`);
  page('Harvest feast 2024'); page('Harvest feast 2025');
  page('Olive oil tasting', `'post_name'=>'olive-oil-tasting'`);
  const suggest = (list) => inside(`$r=array();foreach(${F}suggestions(array(${list.map((a) => `'${a}'`).join()})) as $k=>$v)$r[$k]=array($v['page']['name'],$v['sure']);return $r;`);
  const got = suggest(['/our-winnes', '/our-wine', '/shop/old/our_wines.html', '/conatcts', '/harvest-feast', '/tasting', '/12345', '/', '/xyzzy-plugh', '/2019/05/our-wines-2', '/%e6%97%a5%e6%9c%ac', '/home-page']);
  check('suggestion: one letter, folders, endings, letters in the wrong order', ['/our-winnes', '/our-wine', '/shop/old/our_wines.html'].every((a) => got[a]?.join() === 'Our wines,true') && got['/conatcts']?.join() === 'Contacts,true', JSON.stringify(got));
  check('suggestion: two as good are a doubt', got['/harvest-feast']?.[1] === false && /^Harvest feast/.test(got['/harvest-feast'][0]), JSON.stringify(got));
  check('suggestion: one word of many is a doubt, or nothing', got['/tasting'] === undefined || got['/tasting'][1] === false, JSON.stringify(got));
  check('suggestion: nothing for what says nothing, never the home page', !['/12345', '/', '/xyzzy-plugh', '/%e6%97%a5%e6%9c%ac'].some((a) => a in got) && !Object.values(got).some(([name]) => name === 'Home page'), JSON.stringify(got));
  check('suggestion: speed with many pages', php(`global $wpdb;$v=array();for($i=0;$i<9000;$i++)$v[]="('Bulk $i word".($i%97)."','bulk-$i-word".($i%97)."','publish','post','','','','','',NOW(),NOW(),NOW(),NOW())";foreach(array_chunk($v,1000) as $c)$wpdb->query("INSERT INTO $wpdb->posts (post_title,post_name,post_status,post_type,post_content,post_excerpt,to_ping,pinged,post_content_filtered,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ".implode(',',$c));return 1;`) === 1 && (() => {
    const time = inside(`$a=array();for($i=0;$i<19;$i++)$a[]='/some-old-address-'.$i.'-bulk';$a[]='/our-winnes';$s=microtime(true);$r=${F}suggestions($a);return array(round(microtime(true)-$s,2),$r['/our-winnes']['page']['name']??'');`);
    php(`global $wpdb;$wpdb->query("DELETE FROM $wpdb->posts WHERE post_title LIKE 'Bulk %'");return 1;`);
    return time[0] < 3 && time[1] === 'Our wines' ? true : console.log(time);
  })());
  for (const address of ['/our-winnes', '/our-winnes', '/conatcts', '/feast-harvest', '/nobody-knows-zz']) await guest.open(address);
  text = (await admin.open(`${PAGE}&tab=missing`)).text;
  check('beside each address, its page', /Probably <a[^>]*><strong>Our wines/.test(text) && /Perhaps <a[^>]*><strong>Harvest feast/.test(text) && text.includes('Choose a page') && text.includes('2 addresses below have the name of a page of yours'), text.match(/openplug-forward-all[\s\S]{0,500}/)?.[0]);
  check('nothing is redirected by itself', rows().length === 0 && (await guest.open('/our-winnes')).status === 404);
  text = (await admin.follow(await admin.post(`${PAGE}&tab=missing`, form(text, 'openplug-forward-all')))).text;
  check('accepted together: only those without doubts', rows().map((r) => `${r.source}>${r.target}`).sort().join() === '/conatcts>/contacts/,/our-winnes>/our-wines/' && text.includes('2 addresses redirected') && text.includes('arrives at <strong>Our wines'), JSON.stringify(rows()));
  await goes('accepted: it works', '/our-winnes/', 301, '/our-wines/');
  check('accepted: out of the list', lost().map((r) => r.url).sort().join() === '/feast-harvest,/nobody-knows-zz');
  const undo = decode(text.match(/href="([^"]*openplug_(?:forward_undo|history_turn)[^"]*)"/)[1]);
  text = (await admin.follow(await admin.open(undo))).text;
  check('undo: no redirect, and the addresses are back with their visits', text.includes('Taken back: it is as it was before.') && rows().length === 0 && lost(`url='/our-winnes'`)[0]?.people === '3', JSON.stringify(lost()));
  check('undo: a second click does not do it again', (await admin.follow(await admin.open(undo))).text.includes('Nothing has changed') && rows().length === 0);
  // One, from its button. A page published there later must be seen.
  text = (await admin.open(`${PAGE}&tab=missing`)).text;
  await admin.follow(await admin.open(decode(text.match(new RegExp(`<a class="button button-small" href="([^"]*action=accept[^"]*)"[^>]*Redirect /feast-harvest here`))[1])));
  check('one doubtful page, chosen by a person', /^\/harvest-feast-202[45]\/$/.test(rows()[0]?.target ?? ''), JSON.stringify(rows()));
  page('Harvest feast', `'post_name'=>'feast-harvest'`);
  await goes('a page published there is seen', '/feast-harvest/', 200);
  // From the menu above the list, with one that has no suggestion.
  text = (await admin.open(`${PAGE}&tab=missing`)).text;
  const bulk = form(text, 'class="openplug-list"').filter(([k]) => k !== 'action');
  text = (await admin.follow(await admin.post(`${PAGE}&tab=missing`, [...bulk, ['action', 'accept'], ...lost().map((r) => ['item[]', r.id])]))).text;
  check('several chosen: what has no page stays and is told', text.includes('No page was suggested for <code>/nobody-knows-zz</code>') && lost().map((r) => r.url).join() === '/nobody-knows-zz' && rows(`source IN ('/our-winnes','/conatcts')`).length === 2, JSON.stringify(lost()));
  check('a mark made by hand is refused', (await admin.follow(await admin.post(`${PAGE}&tab=missing`, [...bulk.filter(([k]) => !k.startsWith('known')), ['action', 'accept'], ['item[]', lost()[0].id], [`known[${lost()[0].id}]`, 'home']]))).text.includes('No page was suggested') && lost().length === 1);
  // Choosing another page from the list.
  await post('openplug_forward_save', { target: '', target_page: `p${wines}` }, `${PAGE}&add=1&from=missing&source=%2Fnobody-knows-zz`);
  check('another page: acts only where there is nothing', rows(`source='/nobody-knows-zz'`)[0]?.auto === '2' && lost().length === 0);
  // Published: found again.
  await guest.open('/coming-soon-zz');
  const soon = page('Coming', `'post_name'=>'coming-soon-zz'`);
  check('what is published is no longer lost', soon > 0 && lost().length === 0);
  // The state of the list in the title: never "all well" while people look in vain.
  for (let i = 0; i < 3; i++) await guest.open('/three-times-zz');
  text = (await admin.open(PAGE)).text;
  check('status: people look in vain, with the button', text.includes('People look for 1 address that is not there') && /openplug-warning/.test(text.match(/openplug-status[^"]*/)[0]) && /<a class="button button-primary" href="[^"]*tab=missing"/.test(text), text.match(/openplug-status[\s\S]{0,600}/)?.[0]);
  check('Home says the same', (await admin.open('/wp-admin/admin.php?page=openplug')).text.includes('People look for 1 address that is not there'));
  php(`$o=(array)get_option('openplug_forward');$o['log_missing']=0;update_option('openplug_forward',$o);global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_missing");return 1;`);
  text = (await admin.open(PAGE)).text;
  check('status: not green when nobody writes down what is lost', /openplug-status openplug-off/.test(text) && text.includes('not written down'));
  text = (await admin.follow(await admin.post('/wp-admin/admin-post.php', form((await admin.open(`${PAGE}&tab=missing`)).text, 'value="log_missing"')))).text;
  check('and the button turns the list on', php(`return ${F}settings()->get('log_missing');`) === 1);

  // A redirect that leads to nothing.
  empty();
  php(`${F}save_rule(array('source'=>'/leads-nowhere','target'=>'/not-there-zz/'));return 1;`);
  check('a redirect to nothing: not known before somebody follows it', !(await admin.open(PAGE)).text.includes('Nothing is there'));
  await guest.follow(await guest.open('/leads-nowhere'));
  text = (await admin.open(PAGE)).text;
  check('a redirect to nothing: told, with the button that solves it', text.includes('1 redirect leads to a page that is not there') && /openplug-status openplug-bad/.test(text) && text.includes(`edit=${rows()[0].id}`) && text.includes('Nothing is there'));
  check('a redirect to nothing: in Site Health', inside(`return ${F}health_test()['status'];`) === 'recommended' && inside(`return ${F}health_test()['actions'];`).includes('openplug-forward'));
  page('There now', `'post_name'=>'not-there-zz'`);
  check('and it goes away by itself', !(await admin.open(PAGE)).text.includes('Nothing is there') && inside(`return ${F}health_test()['status'];`) === 'good');
  check('the week in a few words', JSON.stringify(inside(`return ${F}weekly(array())['openplug-forward'];`)).includes('1 redirect was used'));

  // A page is deleted.
  empty();
  const summer = page('Summer <b>offer</b>', `'post_name'=>'summer-offer'`);
  const offers = page('All the offers', `'post_name'=>'offers-all'`);
  php(`${F}save_rule(array('source'=>'/summer-2019','target'=>'/summer-offer/'));${F}save_rule(array('source'=>'/summer-2018','target'=>home_url('/summer-offer'),'code'=>302));return 1;`);
  const trash = async (id, who = admin) => { const list = (await who.open('/wp-admin/edit.php?post_type=page&orderby=date&order=desc')).text; return who.follow(await who.open(decode(list.match(new RegExp(`href="([^"]*post=${id}&(?:amp;|#038;)action=trash[^"]*)"`))[1]), { headers: { referer: `${url}/wp-admin/edit.php?post_type=page` } })); };
  text = (await trash(summer)).text;
  check('deleted: asks where it happened', text.includes('will not find it any more. Where should they go?') && text.includes('<strong>Summer offer</strong> (/summer-offer)') && text.includes('Send them there') && text.includes('assets/forward.js'), text.match(/openplug-forward-notice[\s\S]{0,300}/)?.[0]);
  check('deleted: waits on our page too, and on Home', (await admin.open(PAGE)).text.includes('Where should the visitors of these pages go?') && (await admin.open('/wp-admin/admin.php?page=openplug')).text.includes('1 deleted page: where should its visitors go?'));
  check('deleted: nothing by itself', rows().length === 2 && (await guest.open('/summer-offer/')).status === 404);
  let wrong = await admin.follow(await admin.post('/wp-admin/admin-post.php', [...form(text, 'openplug_forward_deleted'), ['answer', 'page']]));
  check('deleted: no page chosen is told, nothing changes', wrong.text.includes('Choose a page first') && rows().length === 2);
  const fields = form(text, 'openplug_forward_deleted').filter(([k]) => !k.startsWith('target'));
  let answer = await admin.follow(await admin.post('/wp-admin/admin-post.php', [...fields, ['target', 'All the offers'], ['target_page', `p${offers}`], ['answer', 'page']]));
  check('deleted: back to the list, and told', answer.text.includes('Who opens <code>/summer-offer</code> arrives at <strong>All the offers</strong>') && answer.text.includes('2 redirects that led there were moved too') && answer.text.includes('id="the-list"'), answer.text.match(/openplug-forward-told[\s\S]{0,400}/)?.[0]);
  await goes('deleted: visitors go there', '/summer-offer/', 301, '/offers-all/');
  await goes('deleted: no chains', '/summer-2019', 301, '/offers-all/');
  await goes('deleted: a temporary one too', '/summer-2018', 302, '/offers-all/');
  await admin.follow(await admin.open(decode(answer.text.match(/href="([^"]*openplug_(?:forward_undo|history_turn)[^"]*)"/)[1])));
  check('deleted: undone, and asked again', rows().map((r) => r.target).join().replace(url, '') === '/summer-offer/,/summer-offer' && Object.keys(php(`return get_option('openplug_forward_deleted');`)).join() === String(summer), JSON.stringify(rows()));
  answer = await admin.follow(await admin.post('/wp-admin/admin-post.php', [...fields, ['target', ''], ['target_page', `p${offers}`], ['answer', 'page']]));
  const list = await admin.open('/wp-admin/edit.php?post_type=page&post_status=trash');
  await admin.follow(await admin.open(decode(list.text.match(new RegExp(`href="([^"]*post=${summer}&(?:amp;|#038;)action=untrash[^"]*)"`))[1]), { headers: { referer: `${url}/wp-admin/edit.php?post_type=page` } }));
  check('restored as a draft: visitors still arrive somewhere', php(`return get_post_status(${summer});`) === 'draft' && (await guest.open('/summer-offer/')).to === `${url}/offers-all/`);
  php(`wp_publish_post(${summer});return 1;`);
  await goes('published again: seen', '/summer-offer/', 200);
  check('published again: its redirect goes, the others go back', rows().map((r) => r.source + '>' + r.target.replace(url, '')).join() === '/summer-2019>/summer-offer/,/summer-2018>/summer-offer' && !php(`return get_post_meta(${summer},'_openplug_forward_deleted',true);`), JSON.stringify(rows()));
  // Gone for good.
  text = (await trash(summer)).text;
  await admin.follow(await admin.post('/wp-admin/admin-post.php', [...form(text, 'openplug_forward_deleted'), ['answer', 'gone']]));
  const gone = await guest.open('/summer-offer/');
  check('gone for good: 410 with the page of the theme', gone.status === 410 && gone.text.includes('</html>') && !gone.text.includes('wp-die') && /<(?:header|nav|main)\b/.test(gone.text) && lost(`url='/summer-offer'`).length === 0, `${gone.status} ${gone.text.slice(0, 200)}`);
  check('gone for good: said, not shown as broken', (await admin.open(PAGE)).text.includes('Gone for good'));
  // Several, by hand of who can't manage redirects.
  const three = [page('Uno &amp; due', `'post_name'=>'uno-del'`), page('Deux', `'post_name'=>'deux-del'`), page('Drei', `'post_name'=>'drei-del'`)];
  const writer = new Browser();
  await writer.login('writer', 'writer');
  text = (await trash(three[0], writer)).text;
  check('an editor is not asked', !text.includes('openplug-forward-notice') && !text.includes('openplug_forward_deleted'));
  for (const one of three.slice(1)) text = (await trash(one)).text;
  check('several: one line and a button', /these 2 addresses[\s\S]*?Choose where they go/.test(text), text.match(/openplug-forward-notice[\s\S]{0,400}/)?.[0]);
  text = (await admin.open(PAGE)).text;
  check('several: all of them on our page, also those of the editor', text.includes('The same for all 3') && text.includes('<strong>Uno &amp; due</strong>'));
  check('an editor cannot answer', [403, 302].includes((await writer.post('/wp-admin/admin-post.php', [...form(text, 'openplug_forward_deleted'), ['answer', 'gone']])).status) && rows(`code=410`).length === 1);
  answer = await admin.follow(await admin.post('/wp-admin/admin-post.php', [...form(text, 'openplug_forward_deleted'), ['answer', 'nothing']]));
  check('several: do nothing is an answer', answer.text.includes('Nothing was added') && !answer.text.includes('Where should the visitors') && rows(`source LIKE '%-del'`).length === 0);
  php(`wp_set_current_user(0);wp_delete_post(${offers},true);return 1;`);
  check('what a program deletes is not asked', !php(`return get_option('openplug_forward_deleted');`)?.length);
  php(`$o=(array)get_option('openplug_forward');$o['ask_deleted']=0;update_option('openplug_forward',$o);return 1;`);
  check('turned off: no question', !(await trash(page('Quattro'))).text.includes('openplug-forward-notice'));
  php(`$o=(array)get_option('openplug_forward');$o['ask_deleted']=1;update_option('openplug_forward',$o);return 1;`);

  // A site in several languages, whoever manages them.
  empty();
  const about = page('Chi siamo', `'post_name'=>'chi-siamo'`);
  const german = page('Über uns', `'post_name'=>'uber-uns-de'`);
  php(`${F}save_rule(array('source'=>'/no-languages','target'=>'/chi-siamo/','lang'=>0));return 1;`);
  await goes('one language: /de/ is only a folder', '/de/no-languages', 404);
  php(`file_put_contents(WPMU_PLUGIN_DIR.'/openplug-languages.php','<?php add_filter("openplug_languages",function(){return array("it"=>"Italiano","de"=>"Deutsch","fr"=>"Francais");});add_filter("openplug_translations_of",function($n,$i){return in_array($i,array(${about},${german}),true)?array("it"=>${about},"de"=>${german}):array();},10,2);add_filter("openplug_language_of",function($n,$i){return ${german}===$i?"de":"it";},10,2);');return 1;`);
  await new Promise((done) => setTimeout(done, 2200)); // PHP looks for changed files every two seconds.
  php(`wp_update_post(array('ID'=>${about},'post_name'=>'la-cantina'));return 1;`);
  await goes('languages: the main one', '/chi-siamo/', 301, '/la-cantina/');
  await goes('languages: the page in that language', '/de/chi-siamo/?a=1', 301, '/uber-uns-de/?a=1');
  await goes('languages: no translation, the page that is there', '/fr/chi-siamo', 301, '/la-cantina/');
  await goes('languages: the main one, with its code', '/it/chi-siamo', 301, '/la-cantina/');
  await goes('languages: not every folder is a language', '/es/chi-siamo', 404);
  check('languages: a language and nothing else', ![`${url}/uber-uns-de/`, `${url}/la-cantina/`].includes((await guest.open('/de/')).to));
  await goes('languages: those of before keep their meaning', '/de/no-languages', 404);
  await goes('languages: and work as before', '/no-languages', 301, '/la-cantina/');
  text = (await admin.open(`${PAGE}&add=1`)).text;
  check('languages: the choice is there, on', /name="lang" value="1" checked/.test(text.replace(/ checked='checked'/g, ' checked')) && (await admin.open(PAGE)).text.includes('All languages'));
  await add({ source: '/only-here', target: '/la-cantina/', lang: '' });
  const own = rows(`source='/only-here'`)[0];
  await post('openplug_forward_save', {}, `${PAGE}&add=1&source=%2Fevery&target=%2Fla-cantina%2F`);
  await goes('languages: chosen for one written by hand', '/de/every', 301, '/uber-uns-de/');
  check('languages: in the file too', /\/every,\/la-cantina\/,301,exact,1,1/.test((await admin.post('/wp-admin/admin-post.php', form((await admin.open(PAGE)).text, 'openplug_forward_export'))).text), own?.lang);
  check('languages: the suggestion is in the language asked for', inside(`return ${F}suggestions(array('/de/la-cantinna'))['/de/la-cantinna']['page']['name'];`) === 'Über uns');
  const out = await Promise.all(['/de//evil.test/chi-siamo', '/de/%2F%2Fevil.test', '/de/https://evil.test/', '//evil.test/de/chi-siamo'].map((a) => guest.open(url + a)));
  check('languages: no way out of the site', out.every((r) => !r.to || new URL(r.to, url).origin === url), out.map((r) => r.to).join(' '));
  php(`unlink(WPMU_PLUGIN_DIR.'/openplug-languages.php');return 1;`);

  // A site that starts now: three steps.
  empty();
  php(`delete_option('openplug_forward');delete_option('openplug_forward_db');return 1;`);
  await guest.open('/');
  text = (await admin.open(PAGE)).text;
  check('first steps: for who never had the plugin', text.includes('Did this site have other addresses before?') && text.includes('Skip, I do it myself'));
  page('Our history', `'post_name'=>'our-history'`);
  const step = async (fields) => { const now = (await admin.open(PAGE)).text; return (await admin.follow(await admin.post('/wp-admin/admin-post.php', [...form(now, 'value="openplug-forward-setup"').filter(([k]) => !(k in fields)), ...Object.entries(fields)]))).text; };
  text = await step({ old: 'https://www.old-site.example/our-histori.html\n/our-wines\nwww.old-site.example/unknown-thing\n/<script>\n\nhttps://old-site.example/' });
  check('first steps: a page for each, those that work already are told', text.includes('/our-histori.html') && text.includes('value="Our history"') === false && /value="\/our-history\/"/.test(text) && text.includes('It works already: it is the address of “Our wines”') && !text.includes('/<script>'), text.match(/openplug-forward-pairs[\s\S]{0,1200}/)?.[0]);
  text = await step({});
  check('first steps: only what was chosen is added', rows().map((r) => `${r.source}>${r.target}>${r.auto}`).join() === '/our-histori.html>/our-history/>2' && text.includes('data-openplug-forward-try="/our-histori.html"'), JSON.stringify(rows()));
  await goes('first steps: and works', '/our-histori.html', 301, '/our-history/');
  text = await step({});
  check('first steps: done, and the page says how things are', text.includes('1 redirect at work') && !text.includes('openplug-steps') && php(`return ${F}settings()->get('_setup');`) === 'done');
  php(`update_option('openplug_forward',array('_setup'=>'start'));return 1;`);
  text = await step({ old: ' ' });
  check('first steps: nothing to write, nothing to do', text.includes('All set. When a page changes its address') && !text.includes('openplug-steps') && rows().length === 1);
  wp('option', 'delete', 'openplug_forward');
}
