import { Browser, check, finish, form, php, settingsPages, suite, uninstall, url, wp } from './lib.mjs';
import { more } from './more.mjs';
import { careful } from './careful.mjs';
import { browser } from './browser.mjs';
import { brought } from './brought.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-forward';
const admin = new Browser();
const guest = new Browser({ 'user-agent': 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15' });
// The demo holds what its owner tried: the tests start from an empty list.
php(`global $wpdb;foreach(array('rules','missing') as $t)$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_$t");delete_option('openplug_forward');delete_option('openplug_forward_deleted');return 1;`);
await admin.login();
await settingsPages(admin, PAGE, 'openplug_forward');
await suite(admin, 'openplug-forward', { old: 'tools.php' });
const add = async (rule) => {
  const fields = Object.entries({ ...Object.fromEntries(form((await admin.open(`${PAGE}&add=1`)).text, 'openplug_forward_save')), ...rule });
  return admin.follow(await admin.post('/wp-admin/admin-post.php', fields));
};
const goes = async (name, from, status, to) => {
  const r = await guest.open(from);
  check(name, r.status === status && (to === undefined || r.to === (to.startsWith('/') ? url + to : to)), `${r.status} ${r.to}`);
};
await add({ source: '/old/', target: '/new/' });
await add({ source: '/café', target: 'https://example.com/a?x=1#y', code: 302 });
await add({ source: '/blog/', target: '/news/*', kind: 'prefix' });
await add({ source: '^/p-(\\d+)$', target: '/product/$1/', kind: 'regex' });
await add({ source: '/via', target: '', code: 410 });
await goes('exact', '/old', 301, '/new/');
await goes('query passes on', '/old/?a=1&b=é', 301, '/new/?a=1&b=%C3%A9');
await goes('accents and other site', '/caf%C3%A9/?z=2', 302, 'https://example.com/a?x=1&z=2#y');
await goes('starts with', '/blog/2020/one/', 301, '/news/2020/one/');
await goes('not a similar name', '/blogger/', 404);
await goes('regular expression', '/p-12', 301, '/product/12/');
await goes('gone', '/via/', 410);
await goes('login is never redirected', '/wp-login.php', 200);
check('mistakes explained', /has a mistake/.test((await add({ source: '(', target: '/x', kind: 'regex' })).text));
const wrong = await add({ source: '/a "b"', target: '', kind: 'prefix', code: 302 });
check('what was typed comes back', /value="\/a &quot;b&quot;"/.test(wrong.text) && /value="prefix" selected/.test(wrong.text.replace(/ selected='selected'/g, ' selected')) && /value="302" selected/.test(wrong.text.replace(/ selected='selected'/g, ' selected')), wrong.text.match(/<input[^>]*openplug-source[^>]*>/)?.[0]);
check('whole site refused', /whole site/.test((await add({ source: '/', target: '/x', kind: 'prefix' })).text));
check('same address refused', /are the same/.test((await add({ source: '/x', target: '/x/' })).text));
check('no open redirect through //', !/^(https?:)?\/\/evil/.test((await guest.open(`${url}//evil.test/old`)).to ?? ''));

await guest.open('/missing-page/<b>?q=1');
await guest.open('/missing-page/here?q=1');
await guest.open('/missing-page/img.png');
const missing = await admin.open(`${PAGE}&tab=missing`);
check('not found listed', missing.text.includes('>/missing-page/here<') && !missing.text.includes('missing-page/<b>'));
check('what looks like code is apart, and escaped', (await admin.open(`${PAGE}&tab=missing&view=robots`)).text.includes('/missing-page/&lt;b&gt;'));
check('files skipped', !missing.text.includes('img.png'));

const id = php(`return wp_insert_post(['post_type'=>'page','post_title'=>'About us','post_name'=>'about-us','post_status'=>'publish']);`);
const child = php(`return wp_insert_post(['post_type'=>'page','post_title'=>'Story','post_name'=>'story','post_status'=>'publish','post_parent'=>${id}]);`);
php(`return wp_update_post(['ID'=>${id},'post_name'=>'company']);`);
await goes('slug change followed', '/about-us/', 301, '/company/');
await goes('children followed', '/about-us/story/', 301, '/company/story/');
php(`return wp_update_post(['ID'=>${id},'post_name'=>'team']);`);
await goes('no chains', '/about-us/', 301, '/team/');
php(`return wp_update_post(['ID'=>${id},'post_name'=>'about-us']);`);
await goes('back to the first name', '/about-us/', 200);
await goes('children back too', '/about-us/story/', 200);
check('child is there', child > 0);


// A new page at an address that was left.
const news = php(`return wp_insert_post(['post_type'=>'page','post_title'=>'Offers','post_name'=>'offers','post_status'=>'publish']);`);
php(`return wp_insert_post(['post_type'=>'page','post_title'=>'Summer','post_name'=>'summer','post_status'=>'publish','post_parent'=>${news}]);`);
php(`return wp_update_post(['ID'=>${news},'post_name'=>'deals']);`);
await goes('address left, followed', '/offers/', 301, '/deals/');
const again = php(`return wp_insert_post(['post_type'=>'page','post_title'=>'Offers again','post_name'=>'offers','post_status'=>'publish']);`);
await goes('a new page is never hidden by an automatic redirect', '/offers/', 200);
await goes('what is not there is still followed', '/offers/summer/', 301, '/deals/summer/');
await add({ source: '/offers', target: '/written/' });
await goes('who writes a redirect wins over the page', '/offers/', 301, '/written/');
php(`wp_update_post(['ID'=>${again},'post_name'=>'offers-2']);return 1;`);
await goes('renaming a page does not touch what was written', '/offers/', 301, '/written/');

// Addresses as they really arrive.
await goes('links shared on social networks', '/p-12?fbclid=abc', 301, '/product/12/?fbclid=abc');
await add({ source: '/list.asp?id=7', target: '/seven/' });
await goes('old address with a query', '/list.asp?id=7&utm_source=x', 301, '/seven/');
await goes('another query is another page', '/list.asp?id=8', 404);
await goes('capitals do not count', '/OLD/', 301, '/new/');
await goes('capitals do not count in folders', '/Blog/One/', 301, '/news/One/');
await goes('accents count', '/cafe', 404);
await goes('spaces stay', '/blog/a%20b%23c/', 301, '/news/a%20b%23c/');
await add({ source: '/Città', target: '/uno' });
await add({ source: '/citta', target: '/due' });
await goes('similar names are two rules', '/citt%C3%A0', 301, '/uno');
await goes('similar names are two rules, the other', '/citta', 301, '/due');
await add({ source: 'https://old-domain.example/moved', target: 'www.example.com/here' });
await goes('full old address, new one without https', '/moved', 301, 'https://www.example.com/here');
await add({ source: '/wp-json-guide', target: '/guide/' });
await goes('not everything with wp-json is the API', '/wp-json-guide', 301, '/guide/');
await add({ source: '^/enc/(.*)$', target: '/caf%C3%A9/$1', kind: 'regex' });
await goes('codes in the new address stay', '/enc/x', 301, '/caf%C3%A9/x');
await add({ source: '^/tilde~(\\d)$', target: '/t/$1', kind: 'regex' });
await goes('any character in an expression', '/tilde~5', 301, '/t/5');
check('permanent redirects are not remembered for good', /max-age=3600/.test((await guest.open('/old')).headers.get('cache-control')));

// The home page: only itself, not what WordPress and shops do through it.
await add({ source: '/', target: '/welcome/', code: 302 });
await goes('home page', '/', 302, '/welcome/');
await goes('home page with tracking', '/?utm_source=x', 302, '/welcome/?utm_source=x');
await goes('search still works', '/?s=hello', 200);
php(`global $wpdb;return $wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_rules WHERE source='/'");`);

// Circles.
check('a circle is refused', /go in circles/.test((await add({ source: '/new', target: '/old' })).text));
check('a folder inside itself is refused', /go in circles/.test((await add({ source: '/blog2', target: '/blog2/x/*', kind: 'prefix' })).text));
await add({ source: '^/deep/(.*)$', target: '/deep/more/$1', kind: 'regex' });
await goes('an endless expression is ignored', '/deep/x', 404);
await add({ source: '^/.*$', target: '/all/', kind: 'regex' });
await goes('a rule for everything', '/anything', 301, '/all/');
await goes('login works even then', '/wp-login.php', 200);
await goes('the API works even then', '/wp-json/', 200);
check('the admin works even then', (await admin.open(PAGE)).status === 200);
php(`global $wpdb;return $wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_rules WHERE source='^/.*$'");`);

// Attacks: nobody chooses where our links lead.
await add({ source: '^/go(.*)$', target: 'https://example.com$1', kind: 'regex' });
await add({ source: '^/any/(.*)$', target: '$1', kind: 'regex' });
await add({ source: '^/host/(.*)$', target: 'https://$1/', kind: 'regex' });
await add({ source: '^/sub/(\\w+)$', target: 'https://$1.example.com/', kind: 'regex' });
await goes('to another site', '/go/page', 301, 'https://example.com/page');
await goes('part of the name of a site', '/sub/shop', 301, 'https://shop.example.com/');
const own = (to) => !to || new URL(to, url).host === new URL(url).host || new URL(to).host === 'example.com';
for (const bad of ['/go.evil.test/', '/go@evil.test/', '/go:80@evil.test', '/go%5C@evil.test', '/any/https://evil.test/', '/any//evil.test', '/any/%5Cevil.test', '/any/%2F%2Fevil.test', '/any/%09//evil.test', '/host/evil.test', '/blog//evil.test/', '/blog/%0d%0aLocation:%20https://evil.test']) {
  const r = await guest.open(bad);
  check(`stays on the site: ${bad}`, own(r.to) && !/evil\.test$/.test(r.headers.get('refresh') ?? ''), r.to);
}
await goes('broken characters do no harm', '/x%FF%FEy', 404);

// The list of what was not found.
await guest.open('/lost?email=anna@example.test&key=secret', { headers: { referer: 'https://example.org/page?token=secret' } });
await guest.open('/lost?fbclid=1');
await guest.open('/?p=999999&utm_source=x');
const kept = php(`global $wpdb;return $wpdb->get_results("SELECT url,referrer,hits FROM {$wpdb->prefix}openplug_forward_missing WHERE url LIKE '/lost%' OR url LIKE '/?p%'",ARRAY_N);`);
check('no personal data in the list, one row for one address', JSON.stringify(kept) === JSON.stringify([['/lost', 'https://example.org/page', '2'], ['/?p=999999', '', '1']]), JSON.stringify(kept));
check('a flood is kept under the limit', php(`global $wpdb;$t="{$wpdb->prefix}openplug_forward_missing";$v=[];for($i=0;$i<5400;$i++)$v[]="('".md5("f$i")."','/f$i','',1,'2026-01-01 00:00:00')";$wpdb->query("INSERT INTO $t (hash,url,referrer,hits,last_hit) VALUES ".implode(',',$v));
  $_SERVER['REQUEST_URI']='/';global $wp_query;$wp_query->set_404();for($i=0;$i<900;$i++){$_SERVER['REQUEST_URI']="/flood-$i";\\OpenPlug\\Forward\\log_missing();}
  $n=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t");$kept=$wpdb->get_var("SELECT hits FROM $t WHERE url='/lost'");$wpdb->query("DELETE FROM $t WHERE url LIKE '/f%'");return $n<5901&&$kept==='2';`));

const exported = await admin.post('/wp-admin/admin-post.php', form((await admin.open(PAGE)).text, 'openplug_forward_export'));
check('export', exported.text.includes('/old') && exported.headers.get('content-type').includes('csv'), exported.text.slice(0, 200));
const file = new FormData();
form((await admin.open(PAGE)).text, 'openplug_forward_import').forEach(([k, v]) => file.set(k, v));
file.set('file', new Blob(['source,target,code\n/from-csv,/to-csv,308\n"/with,comma",/b,301\n/broken,,301\n']), 'r.csv');
const send = async (text) => {
  const f = new FormData();
  form((await admin.open(PAGE)).text, 'openplug_forward_import').forEach(([k, v]) => f.set(k, v));
  f.set('file', new Blob([text]), 'r.csv');
  return bring(f);
};
// First it shows what is in the file, then it brings it in.
const bring = async (f) => {
  const look = (await admin.follow(await admin.post('/wp-admin/admin-post.php', f))).text;
  const done = (await admin.follow(await admin.post('/wp-admin/admin-post.php', form(look, 'openplug_forward_bring')))).text;
  return `${look.match(/openplug_forward_bring[\s\S]*?<\/form>/)?.[0]} ${done.match(/<div[^>]*notice[\s\S]{0,400}/)?.[0]}`;
};
check('import from Excel', /2 redirects were added/.test(await send('\uFEFF/semi;/colon;302\n/zz-off;/colon;301;exact;0\n')));
await goes('semicolons', '/semi', 302, '/colon');
await goes('turned off stays off', '/zz-off', 404);
check('import says which rows are wrong', /Line 2[\s\S]*Line 4/.test(await send('/i1,/j\n(,/x,301,regex\n/i2,/j\n/i3,\n')));
check('export says what is off', /^"?\/zz-off"?,\/colon,301,exact,0$/m.test((await admin.post('/wp-admin/admin-post.php', form((await admin.open(PAGE)).text, 'openplug_forward_export'))).text));
check('one address, one redirect', /already has another/.test((await admin.follow(await admin.post('/wp-admin/admin-post.php', Object.entries({ ...Object.fromEntries(form((await admin.open(`${PAGE}&edit=${php("global $wpdb;return $wpdb->get_var(\"SELECT id FROM {$wpdb->prefix}openplug_forward_rules WHERE source='/semi'\");")}`)).text, 'openplug_forward_save')), source: '/old' })))).text));
// An update that nobody has seen yet: the table is still the old one.
php(`global $wpdb;$wpdb->query("ALTER TABLE {$wpdb->prefix}openplug_forward_rules DROP COLUMN auto");update_option('openplug_forward_db','0.1.0');wp_clear_scheduled_hook('openplug_forward_daily');return 1;`);
await goes('works right after an update', '/old', 301, '/new/');
check('the table is up to date after one visit', php(`global $wpdb;return (bool)$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}openplug_forward_rules LIKE 'auto'")&&(bool)wp_next_scheduled('openplug_forward_daily');`));
wp('user', 'create', 'writer', 'writer@example.test', '--role=editor', '--user_pass=writer');
const writer = new Browser();
await writer.login('writer', 'writer');
check('only administrators', (await writer.open(PAGE)).status === 403);
const imported = await bring(file);
check('import tells the result', /2 redirects were added/.test(imported), imported);
await goes('imported', '/from-csv/', 308, '/to-csv');
const off = (await admin.open(PAGE)).text.match(/href="([^"]*action=disable[^"]*)"/)[1];
check('row action', /Redirect <code>[^<]+<\/code> is off\./.test((await admin.follow(await admin.open(off))).text));
const hits = php(`global $wpdb;return $wpdb->get_results("SELECT source,target,hits,enabled,auto FROM {$wpdb->prefix}openplug_forward_rules WHERE source='/old' AND kind='exact'",ARRAY_N);`);
check('hits counted', hits.length === 1 && Number(hits[0][2]) >= 2, JSON.stringify(hits));
check('page caches are told when a rule changes, not for the automatic ones', php(`$n=array();foreach(array(0,1) as $auto){$before=did_action('openplug_forward_changed');\\OpenPlug\\Forward\\save_rule(array('source'=>'/told-'.$auto,'target'=>'/x','auto'=>$auto));$n[]=did_action('openplug_forward_changed')-$before;}return $n;`).join() === '1,0');
await more({ admin, guest, PAGE, goes, add });
await careful({ admin, guest, PAGE, goes });
await brought({ guest, goes });
await browser(admin);
const left = uninstall('openplug-forward');
check('nothing left', left.length === 0, left);
finish('forward');
