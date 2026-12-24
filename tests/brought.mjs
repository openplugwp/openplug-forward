// What comes from other plugins, as they keep it; the addresses of before after a change of the permalinks; redirects that
// work only in some days; and ten thousand of them. Called by test.mjs.
import { check, php } from './lib.mjs';

const F = '\\OpenPlug\\Forward\\';
const rows = () => php(`global $wpdb;return array_map(function($r){return implode(' ',array($r->kind,$r->source,$r->target,$r->code,$r->enabled));},$wpdb->get_results("SELECT * FROM {$wpdb->prefix}openplug_forward_rules ORDER BY id"));`);
const empty = () => php(`global $wpdb;$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_forward_rules");delete_option('openplug_forward_structures');update_option('openplug_forward',array('_setup'=>'done'));return 1;`);
const bring = (id) => php(`${F}load_admin();$l=${F}look_at('${id}');if(!$l)return null;${F}bring($l['rows'],false);return array_map(function($r){return $r['source'].': '.$r['wrong'];},array_values(array_filter($l['rows'],function($r){return 'wrong'===$r['state'];})));`);
const lead = async (guest, from) => { const r = await guest.open(from); return `${r.status} ${(r.to ?? '').replace(/^https?:\/\/openplug\.local(?::\d+)?/, '')}`.trim(); };

export async function brought({ guest, goes }) {
  // Rows copied from sites where those plugins had written them.
  empty();
  php(`global $wpdb;$wpdb->query("CREATE TABLE {$wpdb->prefix}rank_math_redirections (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, sources longtext, url_to text, header_code smallint, hits bigint DEFAULT 0, status varchar(25) DEFAULT 'active', created datetime, updated datetime, last_accessed datetime)");
    foreach(array(array(array(array('m-one','exact'),array('m-two/b','exact')),'/arrived/',301,'active'),array(array(array('m-cont','contains')),'/contains/',302,'active'),array(array(array('^m-old/(\\\\\\\\d+)\\\\\\\\.html$','regex')),home_url('/n/$1'),301,'active'),array(array(array('^m-new/(\\\\d+)$','regex')),home_url('/n/$1'),301,'active'),array(array(array('m-gone','exact')),'',410,'active'),array(array(array('m-off','exact')),'/no/',301,'inactive'),array(array(array('m-trash','exact')),'/no/',301,'trashed')) as $r)
      $wpdb->insert($wpdb->prefix.'rank_math_redirections',array('sources'=>serialize(array_map(function($s){return array('ignore'=>'','pattern'=>$s[0],'comparison'=>$s[1]);},$r[0])),'url_to'=>$r[1],'header_code'=>$r[2],'status'=>$r[3]));return 1;`);
  bring('rankmath');
  check('brought: many old addresses for one new', await lead(guest, '/m-one/') === '301 /arrived/' && await lead(guest, '/m-two/b') === '301 /arrived/' && await lead(guest, '/x/m-cont-y/') === '302 /contains/', rows());
  check('brought: an expression kept with its signs twice', await lead(guest, '/m-old/42.html') === '301 /n/42' && await lead(guest, '/m-new/42') === '301 /n/42', rows());
  check('brought: gone, off and in the trash', await lead(guest, '/m-gone') === '410' && await lead(guest, '/m-off') === '404' && !rows().some((r) => r.includes('m-trash')), rows());
  php('global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}rank_math_redirections");return 1;');

  empty();
  const [dead] = php(`global $wpdb;$wpdb->query("CREATE TABLE {$wpdb->prefix}redirects (id mediumint NOT NULL AUTO_INCREMENT, url_from varchar(1024) DEFAULT '', url_to varchar(1024) DEFAULT '', status varchar(12) DEFAULT '301', type varchar(12) DEFAULT 'url', count mediumint DEFAULT 0, UNIQUE KEY id (id))");
    $p=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Brought','post_name'=>'brought'));
    foreach(array(array('e-one','/arrived/','301','url'),array('e-page',$p,'302','post'),array('e-number',$p,'301','url'),array('e-dead','999999','301','post'),array('e-off','/no/','inactive','url')) as $r)$wpdb->insert($wpdb->prefix.'redirects',array_combine(array('url_from','url_to','status','type'),$r));return array(1);`) && bring('eps');
  check('brought: to a page by its number, however it was chosen', await lead(guest, '/e-page') === '302 /brought/' && await lead(guest, '/e-number') === '301 /brought/' && await lead(guest, '/e-one') === '301 /arrived/', rows());
  check('brought: to a page that is gone, told', /^e-dead: The page/.test(dead) && await lead(guest, '/e-off') === '404', dead);
  php('global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}redirects");return 1;');

  empty();
  const quick = php(`update_option('quickppr_redirects',array('/q-one/'=>'/arrived/'));$r=array();foreach(array(array('q-page','1','https://example.com/there','301','publish'),array('q-wait','1','/arrived/','meta','publish'),array('q-not','','https://example.com/no','302','publish')) as $x){$p=wp_insert_post(array('post_type'=>'page','post_status'=>$x[4],'post_title'=>$x[0],'post_name'=>$x[0]));foreach(array('_pprredirect_active'=>$x[1],'_pprredirect_url'=>$x[2],'_pprredirect_type'=>$x[3]) as $k=>$v)update_post_meta($p,$k,$v);$r[]=$p;}${F}load_admin();return array($r,${F}others_here()['quick']['many']);`);
  bring('quick');
  check('brought: the pages that lead elsewhere too', quick[1] === 3 && await lead(guest, '/q-one/') === '301 /arrived/' && await lead(guest, '/q-page/') === '301 https://example.com/there' && await lead(guest, '/q-wait/') === '302 /arrived/' && await lead(guest, '/q-not/') === '200', JSON.stringify([quick[1], rows()]));

  // The server stops in the middle: nothing is brought in, and it is offered again.
  empty();
  try {
    php(`${F}load_admin();add_filter('query',function($q){if(false!==strpos($q,'INSERT INTO')&&false!==strpos($q,'openplug_forward_rules')&&false!==strpos($q,'q-one'))posix_kill(getmypid(),9);return $q;});$m=${F}moves();call_user_func($m['quick']['copy']);return 1;`);
  } catch { /* As expected. */ }
  check('brought: stopped in the middle, it can be done again', rows().length === 0 && php(`${F}load_admin();return ${F}moves()['quick']['left'];`) === 1 && php(`${F}load_admin();call_user_func(${F}moves()['quick']['copy']);return ${F}moves()['quick']['left'];`) === 0 && rows().length === 3, rows());
  php(`delete_option('quickppr_redirects');foreach(json_decode('${JSON.stringify(quick[0])}') as $p)wp_delete_post($p,true);return 1;`);

  // Every form of the permalinks to the next: the oldest addresses still arrive, in one step.
  empty();
  const post = php(`$c=wp_insert_term('Forms','category');$p=wp_insert_post(array('post_title'=>'Formed','post_name'=>'formed','post_status'=>'publish','post_date'=>'2024-03-04 05:06:07','post_category'=>array($c['term_id'])));return array('id'=>$p,'cat'=>$c['term_id']);`);
  const forms = ['/%year%/%monthnum%/%day%/%postname%/', '/%year%/%monthnum%/%postname%', '/archives/%post_id%', '/%category%/%postname%/', '/%postname%/'];
  const change = (form) => { php(`global $wp_rewrite;$wp_rewrite->set_permalink_structure('${form}');$wp_rewrite->flush_rules();return 1;`); php(`define('WP_ADMIN',true);${F}compare_structures();return 1;`); return php(`return array(str_replace(home_url(),'',get_permalink(${post.id})),str_replace(home_url(),'',get_category_link(${post.cat})));`); };
  php(`define('WP_ADMIN',true);${F}compare_structures();return 1;`);
  const olds = forms.map(change);
  const wrong = [];
  for (const [i, [old]] of olds.slice(0, -1).entries()) {
    const seen = await lead(guest, old);
    if (seen !== '301 /formed/') wrong.push(`${forms[i]}: ${old} ${seen}`);
  }
  check('permalinks: every address of before arrives in one step', wrong.length === 0, wrong);
  check('permalinks: another date is another post', await lead(guest, '/2023/03/04/formed/') !== '200' && !(await lead(guest, '/2023/03/04/formed/')).includes('/2023'), await lead(guest, '/2023/03/04/formed/'));
  php(`update_option('category_base','kinds');return 1;`);
  change('/%postname%/');
  check('permalinks: categories too', await lead(guest, '/category/forms/') === '301 /kinds/forms/' && await lead(guest, '/kinds/forms/') === '200', await lead(guest, '/category/forms/'));
  php(`update_option('category_base','');return 1;`);
  change('/%postname%/');
  check('permalinks: and back', await lead(guest, '/category/forms/') === '200' && await lead(guest, '/kinds/forms/') === '301 /category/forms/', await lead(guest, '/kinds/forms/'));
  php(`wp_delete_post(${post.id},true);wp_delete_term(${post.cat},'category');return 1;`);

  // Only in some days, over a page that is there. The days are those of the clock of the site.
  empty();
  php(`update_option('timezone_string','Pacific/Auckland');wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Offer','post_name'=>'offer'));return 1;`);
  const timed = (from, to, target) => php(`$d=function($n){return ${F}moment_of(wp_date('Y-m-d',time()+$n*DAY_IN_SECONDS));};$r=${F}save_rule(array('source'=>'/offer','target'=>'${target}','code'=>301,'starts'=>${from === null ? 'null' : `$d(${from})`},'ends'=>${to === null ? 'null' : `${F}moment_of(wp_date('Y-m-d',time()+${to}*DAY_IN_SECONDS),true)`}));return is_wp_error($r)?$r->get_error_message():$r;`);
  check('days: today is the first and the last', timed(0, 0, '/today/') === true && await lead(guest, '/offer/') === '302 /today/', await lead(guest, '/offer/'));
  check('days: the same day twice is refused', /in some of these days/.test(timed(-3, 5, '/never/')));
  check('days: tomorrow waits', timed(1, 2, '/tomorrow/') === true && await lead(guest, '/offer/') === '302 /today/');
  const moments = php(`global $wpdb;$r=array();foreach(array('starts','ends') as $c)$r[]=wp_date('H:i:s',strtotime($wpdb->get_var("SELECT $c FROM {$wpdb->prefix}openplug_forward_rules WHERE target='/today/'").' UTC'));$r[]=wp_date('Y-m-d H:i',wp_next_scheduled('openplug_forward_moment'));$r[]=wp_date('Y-m-d',time()+DAY_IN_SECONDS).' 00:00';return $r;`);
  check('days: from midnight to midnight there, and the caches are told then', moments[0] === '00:00:00' && moments[1] === '00:00:00' && moments[2] === moments[3], moments);
  php(`global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}openplug_forward_rules SET starts=starts-INTERVAL 1 DAY,ends=ends-INTERVAL 1 DAY");return 1;`);
  check('days: when one ends the next begins', await lead(guest, '/offer/') === '302 /tomorrow/', await lead(guest, '/offer/'));
  php(`global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}openplug_forward_rules SET starts=starts-INTERVAL 9 DAY,ends=ends-INTERVAL 9 DAY");return 1;`);
  check('days: over, the page is seen again', await lead(guest, '/offer/') === '200', await lead(guest, '/offer/'));
  // The clock moves in spring: that day has 23 hours.
  check('days: also when the clock changes', php(`update_option('timezone_string','Europe/Rome');return (strtotime(${F}moment_of('2027-03-28',true))-strtotime(${F}moment_of('2027-03-28')))/3600;`) === 23);
  php(`update_option('timezone_string','');wp_delete_post(get_page_by_path('offer')->ID,true);return 1;`);

  // Ten thousand, brought in together: the time of a visit does not grow.
  empty();
  const start = Date.now();
  const many = php(`$l=array();for($i=0;$i<10000;$i++)$l["/ten-$i/a"]=0===$i%100&&$i<9900?'/ten-'.($i+100).'/a':"/arrived-$i/";$l['/ten-9900/a']='/ten-0/a';update_option('301_redirects',$l);${F}load_admin();$t=microtime(true);$look=${F}look_at('simple');$b=${F}bring($look['rows'],false);return array(count($b[0]['added']),count($b[2]),$b[3],round(microtime(true)-$t,1),round(memory_get_peak_usage()/1e6));`);
  check('ten thousand: all brought in, in less than a minute', many[0] === 10000 && many[2] === 0 && many[3] < 60, JSON.stringify([many, (Date.now() - start) / 1000]));
  check('ten thousand: the long circle among them is off', many[1] === 100, many[1]);
  const times = php(`$r=array();foreach(array('/ten-7777/a','/nothing-here','/ten-7777/b?x=1') as $a){$t=microtime(true);for($i=0;$i<20;$i++)${F}find($a);$r[]=round((microtime(true)-$t)*50,1);}return $r;`);
  check('ten thousand: a visit costs a few milliseconds', times.every((t) => t < 10), times);
  await goes('ten thousand: and arrives', '/ten-7777/a', 301, '/arrived-7777/');
  const again = php(`${F}load_admin();return array_count_values(array_column(${F}look_at('simple')['rows'],'state'));`);
  check('ten thousand: brought in twice, nothing is new', !again.new && (again.same ?? 0) + (again.other ?? 0) === 10000, JSON.stringify(again));
  php(`delete_option('301_redirects');return 1;`);
  empty();
}
