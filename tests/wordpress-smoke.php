<?php
/** Run only with WP-CLI against a disposable, freshly installed WordPress instance. */
if (!defined('WP_CLI') || !WP_CLI) { exit; }
use OpenNewsroom\Plugin;
use OpenNewsroom\Editorial;
use OpenNewsroom\Core;

function onr_assert($condition,string $message):void {
    if (!$condition) { throw new RuntimeException($message); }
}
onr_assert(class_exists(Plugin::class),'Plugin activated');
onr_assert(current_user_can('manage_options'),'Run with an administrator in disposable instance');
$feed='https://example.org/news/feed/';
$article='https://example.org/news/library';
$settings=Plugin::defaults();
$settings['feeds']=$feed;
update_option(Plugin::SETTINGS,$settings,false);
update_option(Plugin::QUEUE,[],false);
delete_option(Plugin::CURSOR);
delete_option(Plugin::HEALTH);
delete_option(Plugin::HISTORY);
update_option(Plugin::SETTINGS,Plugin::defaults(),false);
ob_start();
OpenNewsroom\Admin::page();
$welcome=ob_get_clean();
onr_assert(strpos($welcome,'Add your first source')!==false && strpos($welcome,'name="do" value="scan"')===false,'Guide setup before scanning');
$admin_id=get_current_user_id();
$editor_id=wp_insert_user(['user_login'=>'onr_test_editor','user_pass'=>wp_generate_password(),'role'=>'editor']);
onr_assert(!is_wp_error($editor_id),'Test editor created');
wp_set_current_user($editor_id);
ob_start();
OpenNewsroom\Admin::page();
$welcome=ob_get_clean();
onr_assert(strpos($welcome,'Ask a site administrator')!==false && strpos($welcome,'Add your first source')===false,'Editor instructions');
wp_set_current_user($admin_id);
update_option(Plugin::SETTINGS,$settings,false);
$requests=0;
add_filter('pre_http_request',static function($pre,$args,$url)use($feed,$article,&$requests){
    $requests++;
    if ($url!==$feed) { return new WP_Error('unexpected_request','Unexpected network request in smoke test'); }
    onr_assert($args['redirection']===0 && !empty($args['reject_unsafe_urls']),'Safe request options');
    $rss='<rss version="2.0"><channel><title>Test</title><item><title>New library opens</title><link>'.$article.'</link><pubDate>'.gmdate('D, d M Y H:i:s').' GMT</pubDate></item></channel></rss>';
    return ['headers'=>[],'body'=>$rss,'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[],'filename'=>null];
},10,3);
$report=Plugin::scan();
onr_assert($report['scanned']===1 && $report['new']===1 && $report['successful']===1,'Scan a mocked public RSS source');
$id=Core::fingerprint($article);
$queue=Editorial::normalize(get_option(Plugin::QUEUE));
onr_assert(isset($queue[$id]),'Tip stored');
onr_assert(get_option(Plugin::HEALTH)[$feed]['state']==='ok','Source health recorded');
onr_assert(count(get_option(Plugin::HISTORY))===1,'History recorded');
onr_assert(Plugin::scan()['new']===0,'Repeated scan does not add duplicate');
$row=$queue[$id];$row['note']='Editor smoke-test note';
$make=new ReflectionMethod(Plugin::class,'make_draft');
$make->setAccessible(true);
$blocked=$make->invoke(null,$id,$row,true);
onr_assert(is_wp_error($blocked) && $blocked->get_error_code()==='ai_disabled','AI disabled by default');
onr_assert($requests===2,'Disabled AI did not request another resource');
$post=$make->invoke(null,$id,$row,false);
onr_assert(is_int($post) && get_post_status($post)==='draft','Manual draft created, never published');
onr_assert(get_post_meta($post,Plugin::SOURCE_META,true)===$article,'Source attached');
onr_assert(get_post_meta($post,'_opennewsroom_review',true)['note']==='Editor smoke-test note','Private note copied');
onr_assert($make->invoke(null,$id,$row,false)===$post,'Duplicate draft links matching post');
ob_start();
OpenNewsroom\Admin::page();
$html=ob_get_clean();
onr_assert(strpos($html,'New library opens')!==false && strpos($html,'Editorial queue')!==false,'Queue dashboard renders');
$_GET['result']='drafted';
$_GET['draft_id']=(string)$post;
ob_start();
OpenNewsroom\Admin::page();
$notice=ob_get_clean();
onr_assert(strpos($notice,'>Open post</a>')!==false,'Open post from confirmation');
$deny_edit=static function($caps,$cap) { return $cap==='edit_post' ? ['do_not_allow'] : $caps; };
add_filter('map_meta_cap',$deny_edit,10,2);
ob_start();
OpenNewsroom\Admin::page();
$restricted=ob_get_clean();
onr_assert(strpos($restricted,'>Open post</a>')===false,'Respect post permissions');
remove_filter('map_meta_cap',$deny_edit,10);
unset($_GET['result'],$_GET['draft_id']);
wp_delete_post($post,true);
update_option(Plugin::SETTINGS,Plugin::defaults(),false);
update_option(Plugin::QUEUE,[],false);
define('ONR_DISPOSABLE_DEMO',true);
require (getenv('GITHUB_WORKSPACE') ?: getcwd()).'/demo/seed.php';
$demo_rows=get_option(Plugin::QUEUE);
onr_assert(count($demo_rows)===3 && Editorial::counts($demo_rows)['high']===1,'Demo includes three fictional leads');
foreach ($demo_rows as $demo_row) {
    onr_assert(strpos($demo_row['url'],home_url('/'))===0,'Local demo source');
}
onr_assert(Plugin::settings()['provider']==='none' && Plugin::settings()['feeds']==='','No live demo services');
WP_CLI::success('OpenNewsroom WordPress smoke checks passed.');
