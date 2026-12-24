// What an independent review found: circles, false alarms, addresses already solved, sites in a folder.
// Called by test.mjs.
import { check, form, php, url, wp } from './lib.mjs';

const F = '\\OpenPlug\\Forward\\';
const page = (title, slug) => php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'${title}','post_name'=>'${slug}','post_content'=>'x'));`);
const rows = (where = '1=1') => php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_forward_rules WHERE ${where} ORDER BY id",ARRAY_A);`);
const lost = (where = '1=1') => php(`global $wpdb;return $wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_forward_missing WHERE ${where} ORDER BY url",ARRAY_A);`);
const empty = () => php(`global $wpdb;foreach(array('rules','missing') as $t)$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_$t");delete_option('openplug_forward_deleted');update_option('openplug_forward',array('_setup'=>'done'));return 1;`);
const add = (...list) => php(`$r=array();foreach(json_decode('${JSON.stringify(list)}',true) as $x)$r[]=${F}save_rule($x);return array_map('is_wp_error',$r);`);
const plain = (link) => link.replace(/&(?:#0?38|amp);/g, '&').replaceAll('%5B', '[').replaceAll('%5D', ']');
const told = (text) => (text.match(/<div class="notice[^>]*openplug-forward-told[\s\S]*?<\/div>/) ?? text.match(/<div[^>]*id="setting-error[\s\S]*?<\/div>/) ?? text.match(/<p[^>]*openplug-forward-wrong[\s\S]*?<\/p>/) ?? [''])[0].replace(/<(?!a )[^>]+>/g, '').replace(/\s+/g, ' ');
const state = (text) => (text.match(/openplug-status openplug-(\w+)[\s\S]{0,700}/) ?? ['']).join(' ').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const pause = (ms) => new Promise((done) => setTimeout(done, ms));

export async function careful({ admin, guest, PAGE, goes }) {
  /** Every address a visitor passes, to the end. */
  const chase = async (from) => { const seen = [from]; let r = await guest.open(from); while (r.to && seen.length < 9) { seen.push(r.to.replace(url, '')); r = await guest.open(r.to); } return `${seen.join(' ')} ${r.status}`; };
  const post = async (action, fields, where = PAGE) => (await admin.follow(await admin.post('/wp-admin/admin-post.php', [...form((await admin.open(where)).text, action).filter(([k]) => !(k in fields)), ...Object.entries(fields)]))).text;
  const save = (fields, where = `${PAGE}&add=1`) => post('openplug_forward_save', fields, where);
  const trash = async (id) => { const list = (await admin.open('/wp-admin/edit.php?post_type=page&orderby=date&order=desc')).text; return (await admin.follow(await admin.open(plain(list.match(new RegExp(`href="([^"]*post=${id}&(?:amp;|#038;)action=trash[^"]*)"`))[1]), { headers: { referer: `${url}/wp-admin/edit.php?post_type=page` } }))).text; };
  const undo = async (text, tab = '') => (await admin.follow(await admin.open(plain(text.match(/href="([^"]*openplug_(?:forward_undo|history_turn)[^"]*)"/)?.[1] ?? '/nothing-to-undo'), { headers: { referer: url + PAGE + tab } }))).text;
  const act = async (action, id, tab = '') => (await admin.follow(await admin.open(plain((await admin.open(PAGE + tab)).text.match(new RegExp(`href="([^"]*action=${action}&(?:amp;|#038;)item=${id}&[^"]*)"`))?.[1] ?? '/no-such-action')))).text;
  let text;

  // A page gets a new address, another takes the old one, then both are deleted: nobody goes round and round.
  empty();
  const first = page('Circle menu', 'circle-menu');
  php(`wp_update_post(array('ID'=>${first},'post_name'=>'circle-carta'));return 1;`);
  const second = page('Circle menu two', 'circle-menu');
  await trash(first);
  text = await post('openplug_forward_deleted', { target: '/circle-menu/', target_page: `p${second}`, answer: 'page' });
  check('circle: visitors of the first arrive at the second', await chase('/circle-carta/') === '/circle-carta/ /circle-menu/ 200' && await chase('/circle-menu/') === '/circle-menu/ 200');
  check('circle: the redirect that would lead back is gone', rows().map((r) => `${r.source}>${r.target}`).join() === '/circle-carta>/circle-menu/', JSON.stringify(rows()));
  text = await undo(text);
  check('circle: Undo brings it back', rows().map((r) => `${r.source}>${r.target}`).join() === '/circle-menu>/circle-carta/', JSON.stringify(rows()));
  await post('openplug_forward_deleted', { target: '/circle-menu/', target_page: `p${second}`, answer: 'page' });
  text = await trash(second);
  check('circle: asked for the second too', text.includes('openplug-forward-notice'));
  text = await post('openplug_forward_deleted', { answer: 'nothing' });
  check('circle: doing nothing says what else leads there, with a button', /1 redirect leads to \/circle-menu: its visitors will not find anything either/.test(told(text)) && /href="[^"]*s=%2Fcircle-menu/.test(text), told(text));
  check('circle: both deleted, and it ends', await chase('/circle-menu/') === '/circle-menu/ 404' && await chase('/circle-carta/') === '/circle-carta/ /circle-menu/ 404', `${await chase('/circle-menu/')} | ${await chase('/circle-carta/')}`);
  text = state((await admin.open(PAGE)).text);
  check('circle: the page is not green', /1 redirect leads to a page that is not there/.test(text), text);

  // The same circle already in the database, made by an earlier version: stopped, and told.
  empty();
  add({ source: '/ring-a', target: '/ring-b/', auto: 2 });
  php(`global $wpdb;$wpdb->insert($wpdb->prefix.'openplug_forward_rules',array('source'=>'/ring-b','target'=>'/ring-a/','auto'=>1));return 1;`);
  check('circle: one that is there already is stopped', await chase('/ring-a') === '/ring-a 404' && await chase('/ring-b') === '/ring-b 404', `${await chase('/ring-a')} | ${await chase('/ring-b')}`);
  text = (await admin.open(PAGE)).text;
  check('circle: and told, with the button', /\/ring-[ab] leads to \/ring-[ab]\/, which leads back to it: nobody arrives/.test(state(text)) && /Choose another page/.test(state(text)) && text.includes('It leads back here'), state(text));
  const ring = page('Ring', 'ring-b');
  check('circle: a page published there ends it', await chase('/ring-a') === '/ring-a /ring-b/ 200' && await chase('/ring-b/') === '/ring-b/ 200');
  check('circle: and the page is green again', /openplug-good|2 redirects at work/.test(state((await admin.open(PAGE)).text)), state((await admin.open(PAGE)).text));
  php(`wp_delete_post(${ring},true);return 1;`);
  // One written by hand and one that acts only where there is nothing.
  empty();
  php(`global $wpdb;foreach(array(array('/mix-a','/mix-b/',0),array('/mix-b','/mix-a/',2)) as $x)$wpdb->insert($wpdb->prefix.'openplug_forward_rules',array('source'=>$x[0],'target'=>$x[1],'auto'=>$x[2]));return 1;`);
  check('circle: also half of one kind and half of the other', await chase('/mix-a') === '/mix-a /mix-b/ 404' && await chase('/mix-b') === '/mix-b 404', `${await chase('/mix-a')} | ${await chase('/mix-b')}`);

  // Two addresses not found, each sent to the other.
  empty();
  await guest.open('/round-x'); await guest.open('/round-y');
  text = await save({ source: '/round-x', target: '/round-y' }, `${PAGE}&add=1&from=missing&source=%2Fround-x`);
  check('circle: the first is fine', told(text).includes('Redirect saved') && rows().length === 1, told(text));
  text = await save({ source: '/round-y', target: '/round-x' }, `${PAGE}&add=1&from=missing&source=%2Fround-y`);
  check('circle: the second is refused, and nothing is saved', /go in circles/.test(told(text)) && rows().length === 1 && await chase('/round-x') === '/round-x /round-y 404', JSON.stringify([told(text), rows(), await chase('/round-x'), text.match(/[^>]{0,80}in circles[^<]*/)?.[0], text.match(/notice[\s\S]{0,300}/)?.[0]]));
  await save({ source: '/round-z', target: '/round-x' });
  text = await save({ source: '/round-y', target: '/round-z' });
  check('circle: of three too, with the right words', /go in circles/.test(told(text)) && rows(`source='/round-y'`).length === 0, told(text));
  // A redirect asleep under a page is not a circle.
  empty();
  const awake = page('Awake', 'awake-page');
  php(`global $wpdb;$wpdb->insert($wpdb->prefix.'openplug_forward_rules',array('source'=>'/awake-page','target'=>'/asleep-old/','auto'=>1));return 1;`);
  text = await save({ source: '/asleep-old', target: 'Awake', target_page: `p${awake}` });
  check('no circle where a page is', told(text).includes('Redirect saved') && await chase('/asleep-old') === '/asleep-old /awake-page/ 200', told(text));
  // The same with a category, whose address is not that of a post.
  empty();
  php(`$t=wp_insert_term('Careful cat','category',array('slug'=>'careful-cat'));wp_insert_post(array('post_status'=>'publish','post_title'=>'Careful post','post_category'=>array($t['term_id'])));wp_insert_term('Careful void','category',array('slug'=>'careful-void'));global $wpdb;$wpdb->insert($wpdb->prefix.'openplug_forward_rules',array('source'=>'/category/careful-cat','target'=>'/cat-old/','auto'=>1));return 1;`);
  add({ source: '/cat-old', target: '/category/careful-cat/' });
  check('no circle where a category is', await chase('/cat-old') === '/cat-old /category/careful-cat/ 200', await chase('/cat-old'));
  const there = php(`$r=array();foreach(array('/category/careful-cat/','/category/careful-cat','/category/careful-void/','/category/no-such-cat/','/category/careful-cat/page/99/','/awake-page/','/awake-page/#top','/no-such-page/','/','/?s=wine','/?p=999999','/author/admin/','/author/nobody-zz/','/'.gmdate('Y').'/','/1987/','/feed/','/wp-content/none.pdf','https://example.com/') as $a)$r[$a]=${F}something_at($a);return $r;`);
  const really = {};
  for (const address of Object.keys(there).filter((a) => a.startsWith('/') && !a.includes('#'))) really[address] = (await guest.follow(await guest.open(address, { headers: { 'x-openplug-trial': '1' } }))).status === 200;
  const differ = Object.keys(really).filter((a) => really[a] !== there[a] && a !== '/feed/'); // Of a feed we can't tell.
  check('what is at an address, as WordPress answers', differ.length === 0 && there['/awake-page/#top'] && !there['https://example.com/'], `${differ} ${JSON.stringify(there)} ${JSON.stringify(really)}`);

  // Turned on again, a redirect must not go in circles either.
  empty();
  add({ source: '/on-a', target: '/on-b', enabled: 0 }, { source: '/on-b', target: '/on-a' });
  text = await act('enable', rows(`source='/on-a'`)[0].id);
  check('turning on what would go in circles is refused, with a button', /\/on-a stays off: it would go in circles/.test(told(text)) && told(text).includes('Choose another page') && rows(`source='/on-a'`)[0].enabled === '0', told(text));

  // Addresses that a redirect answers now are not looked for in vain any more.
  empty();
  for (const address of ['/solved/one', '/solved/two', '/Solved-Case', '/solved-not']) for (let i = 0; i < 3; i++) await guest.open(address);
  await guest.open('/solved/kept');
  php(`global $wpdb;$wpdb->update($wpdb->prefix.'openplug_forward_missing',array('ignored'=>1),array('url'=>'/solved/kept'));return 1;`);
  check('solved: four before', state((await admin.open(PAGE)).text).includes('People look for 4 addresses'));
  const wines = page('Solved wines', 'solved-wines');
  text = await save({ source: '/solved', target: 'Solved wines', target_page: `p${wines}`, kind: 'prefix' });
  check('solved: a folder answers all of them', lost().map((r) => r.url).join() === '/Solved-Case,/solved-not,/solved/kept', lost().map((r) => r.url).join());
  await undo(text);
  check('solved: Undo of a redirect just added, and the addresses are back with their visits', rows().length === 0 && lost('ignored=0 AND people=3').length === 4, JSON.stringify([rows(), lost()]));
  await save({ source: '/solved', target: 'Solved wines', target_page: `p${wines}`, kind: 'prefix', enabled: '0' });
  check('solved: not by one that is off', lost('ignored=0').length === 4 && rows()[0].enabled === '0', JSON.stringify(rows()));
  await act('enable', rows()[0].id);
  check('solved: when it is turned on', lost('ignored=0').map((r) => r.url).join() === '/Solved-Case,/solved-not', lost().map((r) => r.url).join());
  const file = new FormData();
  form((await admin.open(PAGE)).text, 'openplug_forward_import').forEach(([k, v]) => file.set(k, v));
  file.set('file', new Blob(['/solved-case,/solved-wines/\n']), 'r.csv');
  const look = await admin.follow(await admin.post('/wp-admin/admin-post.php', file));
  await admin.follow(await admin.post('/wp-admin/admin-post.php', form(look.text, 'openplug_forward_bring')));
  check('solved: by a file, whatever the capitals', lost('ignored=0').map((r) => r.url).join() === '/solved-not' && state((await admin.open(PAGE)).text).includes('People look for 1 address '), lost().map((r) => r.url).join());
  add({ source: '^/solved-n', target: '/solved-wines/?', kind: 'regex' });
  php(`do_action('openplug_forward_daily');return 1;`);
  check('solved: whatever is left, at night', lost('ignored=0').length === 0, JSON.stringify(lost()));

  // One odd visit does not make a good redirect look broken.
  empty();
  add({ source: '/old-careful', target: '/category/careful-cat/' }, { source: '/old-endpoint', target: '/careful-endpoint/' }, { source: '/old-query', target: '/careful-none/?color=red' });
  check('alarm: the redirect works', await chase('/old-careful') === '/old-careful /category/careful-cat/ 200');
  await pause(1100);
  await guest.open('/category/careful-cat/?paged=99');
  await guest.open('/careful-endpoint/?odd=1');
  text = (await admin.open(PAGE)).text;
  check('alarm: not for the page 99 of a category that is there, nor for an odd question', !text.includes('Nothing is there') && !/openplug-bad/.test(text.match(/openplug-status[^"]*/)[0]), state(text));
  check('alarm: and what is there is not in the list', lost().map((r) => r.url).join() === '/careful-endpoint', JSON.stringify(lost()));
  await guest.open('/careful-endpoint/?utm_source=x');
  await guest.follow(await guest.open('/old-query'));
  text = (await admin.open(PAGE)).text;
  check('alarm: yes when the address itself is not there, also with a query of its own', state(text).includes('2 redirects lead to pages that are not there'), state(text));

  // A table made before this review.
  php(`global $wpdb;$wpdb->query("ALTER TABLE {$wpdb->prefix}openplug_forward_missing DROP COLUMN plain");update_option('openplug_forward_db','1.1.0');return 1;`);
  await guest.open('/after-the-change');
  check('the tables follow', lost(`url='/after-the-change'`)[0]?.plain === '1' && rows().length === 3, JSON.stringify(lost()));

  // Gone in one language wins over the redirect of the main one.
  empty();
  add({ source: '/gone-old', target: '/solved-wines/', lang: 1, auto: 2 }, { source: '/it/gone-old', target: '', code: 410, auto: 2 }, { source: '/ring-l', target: '/it/ring-m', lang: 1, auto: 2 });
  php(`file_put_contents(WPMU_PLUGIN_DIR.'/openplug-languages.php','<?php add_filter("openplug_languages",function(){return array("en"=>"English","it"=>"Italiano");});');return 1;`);
  await pause(2200);
  await goes('gone in a language stays gone', '/it/gone-old', 410);
  await goes('and the others follow', '/gone-old', 301, '/solved-wines/');
  text = await save({ source: '/ring-m', target: '/it/ring-l', lang: '1' });
  check('circle: through a language', /go in circles/.test(told(text)) && await chase('/it/ring-l') === '/it/ring-l /it/ring-m 404', `${told(text)} ${await chase('/it/ring-l')}`);
  php(`unlink(WPMU_PLUGIN_DIR.'/openplug-languages.php');return 1;`);
  await pause(2200);

  // What happened, with Undo.
  empty();
  add({ source: '/say-one', target: '/solved-wines/' }, { source: '/say-two', target: '/solved-wines/' }, { source: '/solved-wines', target: '/awake-page/' });
  php(`global $wpdb;$wpdb->update($wpdb->prefix.'openplug_forward_rules',array('hits'=>9),array('source'=>'/say-one'));return 1;`);
  const [one, two, over] = rows().map((r) => r.id);
  text = await act('delete', one);
  check('deleted: what happened and what now', told(text).includes('Redirect /say-one deleted. Who opens it will not find anything.'), told(text));
  await undo(text);
  check('deleted: undone, with its visits', rows(`source='/say-one'`)[0]?.hits === '9' && rows().length === 3, JSON.stringify(rows()));
  text = await act('disable', over);
  check('off: the page under it is seen', told(text).includes('Redirect /solved-wines is off. Who opens it sees the page that is there.'), told(text));
  await undo(text);
  check('off: undone', rows(`source='/solved-wines'`)[0].enabled === '1');
  await act('disable', two);
  text = await act('enable', two);
  check('on: where it leads, and tried', /Redirect \/say-two is on\. Who opens \/say-two arrives at Solved wines\./.test(told(text)) && text.includes('data-openplug-forward-try="/say-two"'), told(text));
  const bulk = form((await admin.open(PAGE)).text, 'class="openplug-list"').filter(([k]) => k !== 'action');
  text = (await admin.follow(await admin.post(PAGE, [...bulk, ['action', 'delete'], ['item[]', one], ['item[]', two]]))).text;
  check('several deleted: how many, with Undo', told(text).includes('2 redirects deleted.') && rows().length === 1, told(text));
  await undo(text);
  check('several deleted: undone', rows().length === 3);
  await guest.open('/say-lost');
  text = await post('openplug_forward_save', { target: '/awake-page/' }, `${PAGE}&edit=${one}`);
  await undo(text);
  check('changed: Undo brings back what it was', rows(`source='/say-one'`)[0]?.target === '/solved-wines/' && rows(`source='/say-one'`)[0].hits === '9', JSON.stringify(rows()));
  text = await save({ source: '/say-one', target: '/awake-page/' });
  check('added over another: told', told(text).includes('takes the place of the redirect this address had before') && rows().length === 3, told(text));
  const [row] = lost(`url='/say-lost'`);
  const list = form((await admin.open(`${PAGE}&tab=missing`)).text, 'class="openplug-list"').filter(([k]) => k !== 'action');
  text = (await admin.follow(await admin.post(`${PAGE}&tab=missing`, [...list, ['action', 'delete'], ['item[]', row.id]]))).text;
  check('an address deleted from the list: told, with Undo', told(text).includes('1 address deleted from the list. If somebody asks for it again, it comes back.') && lost().length === 0, told(text));
  text = await undo(text, '&tab=missing');
  check('and back, in the same list', lost(`url='/say-lost'`).length === 1 && text.includes('Addresses visitors did not find'));

  // A page deleted where an older redirect wakes up: its visitors arrive already.
  empty();
  const sleeper = page('Sleeper', 'sleeper-page');
  add({ source: '/sleeper-page', target: '/awake-page/', auto: 1 });
  check('deleted: not asked when visitors arrive already', !(await trash(sleeper)).includes('openplug-forward-notice') && await chase('/sleeper-page/') === '/sleeper-page/ /awake-page/ 200');

  // Many long addresses asked for by a stranger.
  const time = php(`require_once WP_PLUGIN_DIR.'/openplug-forward/includes/pages.php';global $wpdb;$w=explode(' ','market window garden summer holiday kitchen recipe travel family weekend history museum concert painting mountain river cycling festival chocolate restaurant');
    $v=array();for($i=0;$i<1900;$i++){$t=array();for($j=0;$j<9;$j++)$t[]=$w[($i*7+$j*$j*3+$j*($i%13))%20].($j%4?'':chr(97+$i%26));$v[]="('Heavy ".implode(' ',$t)."','heavy-".implode('-',$t)."-$i','publish','post','','','','','',NOW(),NOW(),NOW(),NOW())";}
    foreach(array_chunk($v,500) as $c)$wpdb->query("INSERT INTO $wpdb->posts (post_title,post_name,post_status,post_type,post_content,post_excerpt,to_ping,pinged,post_content_filtered,post_date,post_date_gmt,post_modified,post_modified_gmt) VALUES ".implode(',',$c));
    $a=array();for($i=0;$i<20;$i++){$t=array();for($j=0;$j<12;$j++)$t[]=$w[($i+$j*3)%20].'s';$a[]='/'.implode('-',$t).'-'.$i;}
    $s=microtime(true);${F}suggestions($a);$s=microtime(true)-$s;$wpdb->query("DELETE FROM $wpdb->posts WHERE post_title LIKE 'Heavy %'");return $s;`);
  check('suggestions: many long addresses do not slow the page down', time < 1, time);

  // The first steps: what was cleared stays cleared, what was typed stays, and why it is wrong is beside it.
  empty();
  page('Quince menu', 'quince-menu'); page('Quince contacts', 'quince-contacts');
  php(`update_option('openplug_forward',array('_setup'=>'start'));return 1;`);
  const step = (fields) => post('value="openplug-forward-setup"', fields);
  const long = Array.from({ length: 51 }, (_, i) => `/long-${i}`).join('\n');
  text = await step({ old: long });
  check('first steps: a list too long is not lost', text.includes('That is a long list') && text.includes('/long-50'), told(text));
  text = await step({ old: '/quince-menus\n/quince-contcats\n/quince-prices' });
  const place = Object.fromEntries([...text.matchAll(/name="to\[(\d)\]\[old\]" value="([^"]+)"/g)].map((m) => [m[2], m[1]]));
  check('first steps: both suggested', text.includes('data-name="Quince menu"') && text.includes('data-name="Quince contacts"'));
  text = await step({ [`to[${place['/quince-menus']}][target]`]: '', [`to[${place['/quince-menus']}][page]`]: '', [`to[${place['/quince-prices']}][target]`]: 'Quince pricelist' });
  check('first steps: what is wrong is told, beside the field too', /1 address is not right yet/.test(text) && /aria-describedby="openplug-forward-where-\d-wrong" aria-invalid="true"/.test(text) && /id="openplug-forward-where-\d-wrong">No published page is called “Quince pricelist”/.test(text), told(text));
  check('first steps: what was typed stays, what was cleared stays cleared', text.includes('value="Quince pricelist"') && !text.includes('data-name="Quince menu"') && rows().map((r) => r.source).join() === '/quince-contcats', JSON.stringify(rows()));
  check('first steps: also after opening the page again', (await admin.open(PAGE)).text.includes('value="Quince pricelist"'));
  text = await step({ [`to[${place['/quince-prices']}][target]`]: '' });
  check('first steps: nothing is added for what is empty', rows().map((r) => r.source).join() === '/quince-contcats' && text.includes('data-openplug-forward-try="/quince-contcats"'), JSON.stringify(rows()));
  text = (await admin.open(`${PAGE}&setup=where`)).text;
  text = (await admin.follow(await admin.post('/wp-admin/admin-post.php', form(text, 'value="openplug-forward-setup"').map(([k, v]) => [k, /\[(target|page)\]$/.test(k) ? '' : v])))).text;
  check('first steps: gone back and cleared, it is taken away', rows().length === 0 && text.includes('You left them all empty'), JSON.stringify(rows()));

  // A site in a folder of its domain: /old means /shop/old.
  empty();
  const menu = php(`return get_page_by_path('quince-menu')->ID;`);
  const root = php(`return get_option('home');`);
  add({ source: '/written-before', target: '/quince-menu/' });
  wp('option', 'update', 'home', `${root}/shop`);
  try {
    check('folder: the site is really there', (await guest.open('/shop/quince-menu/')).status === 200);
    text = (await admin.open(`${PAGE}&add=1`)).text;
    check('folder: the example shows it', text.includes('placeholder="/shop/old-page"'));
    text = await save({ source: '/old-quince', target: 'Quince menu', target_page: `p${menu}` });
    check('folder: the whole address is told', told(text).includes('Who opens /shop/old-quince arrives at Quince menu.'), told(text));
    check('folder: and visitors arrive', await chase('/shop/old-quince') === '/shop/old-quince /shop/quince-menu/ 200', await chase('/shop/old-quince'));
    await save({ source: '/shop/old-two', target: '/quince-menu/' });
    await save({ source: 'https://old-domain.example/old-three', target: '/shop/quince-menu/' });
    await save({ source: 'old-four/*', target: '/quince-menu/', kind: 'prefix' });
    await save({ source: `${root}/shop/old-five`, target: 'https://example.com/x' });
    check('folder: however it is written', rows().slice(2).map((r) => `${r.source}>${r.target}`).join() === '/shop/old-two>/shop/quince-menu/,/shop/old-three>/shop/quince-menu/,/shop/old-four>/shop/quince-menu/,/shop/old-five>https://example.com/x', JSON.stringify(rows().map((r) => [r.source, r.target])));
    text = await save({ source: `${root}/elsewhere`, target: '/quince-menu/' });
    check('folder: an address outside it is refused, and why', /is outside this site, which starts at \/shop\//.test(told(text)) && rows(`source LIKE '%elsewhere'`).length === 0, told(text));
    const before = rows(`source='/written-before'`)[0];
    text = await post('openplug_forward_save', {}, `${PAGE}&edit=${before.id}`);
    const after = rows(`source='/written-before'`)[0];
    check('folder: one written before stays as it was, and is told', JSON.stringify(before) === JSON.stringify(after) && told(text).includes('/written-before is outside this site'), `${JSON.stringify(after)} ${told(text)}`);
    check('folder: in the list too', (await admin.open(PAGE)).text.includes('Outside the site: write it with /shop in front'));
    text = await save({ source: '^/shop/r(\\d)$', target: '/shop/quince-menu/?r=$1', kind: 'regex' });
    check('folder: an expression is taken as it is', await chase('/shop/r5') === '/shop/r5 /shop/quince-menu/?r=5 200', JSON.stringify(rows(`kind='regex'`)));
    php(`global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_rules");update_option('openplug_forward',array('_setup'=>'start'));return 1;`);
    text = await step({ old: `/quince-menuu\nhttps://old-domain.example/quince-contcts` });
    check('folder: the first steps too', text.includes('<code>/shop/quince-menuu</code>') && text.includes('<code>/shop/quince-contcts</code>') && text.includes('data-name="Quince menu"'), text.match(/openplug-forward-pairs[\s\S]{0,600}/)?.[0]);
    await step({});
    check('folder: and they work', await chase('/shop/quince-menuu') === '/shop/quince-menuu /shop/quince-menu/ 200', JSON.stringify(rows()));
    text = await (async () => { php(`update_option('openplug_forward',array('_setup'=>'start'));return 1;`); return step({ old: `/quince-x\n${root}/outside` }); })();
    check('folder: an address outside is told, and the list is not lost', text.includes('is outside this site') && text.includes('/quince-x\n') && php(`return ${F}settings()->get('_setup');`) !== 'where', told(text));
  } finally {
    wp('option', 'update', 'home', root);
  }
  empty();
}
