<?php
namespace OpenNewsroom;

if (!defined('ABSPATH')) { exit; }

final class Plugin {
    const SETTINGS = 'opennewsroom_settings';
    const QUEUE = 'opennewsroom_queue';
    const STATUS = 'opennewsroom_status';
    const LOCK = 'opennewsroom_lock';
    const CRON = 'opennewsroom_scan_hourly';
    const USAGE = 'opennewsroom_ai_daily';
    const SOURCE_META = '_opennewsroom_source';
    const HEALTH = 'opennewsroom_source_health';
    const HISTORY = 'opennewsroom_scan_history';
    const CURSOR = 'opennewsroom_scan_cursor';
    const VERSION = '0.3.0';

    public static function boot(): void {
        add_action('admin_menu', [self::class,'menu']);
        add_action('admin_post_opennewsroom_settings', [self::class,'save']);
        add_action('admin_post_opennewsroom_action', [self::class,'action']);
        add_action(self::CRON, [self::class,'scan']);
        add_action('add_meta_boxes', [self::class,'metabox']);
        add_action('admin_enqueue_scripts', [Admin::class,'assets']);
    }

    public static function defaults(): array {
        return ['feeds'=>'','scheduling'=>0,'max_age'=>7,'language'=>'English','provider'=>'none','model'=>'','ai_limit'=>0];
    }
    public static function settings(): array {
        return wp_parse_args((array)get_option(self::SETTINGS,[]),self::defaults());
    }
    public static function activate(): void {
        add_option(self::SETTINGS,self::defaults(),'','no');
        add_option(self::QUEUE,[],'','no');
    }
    public static function deactivate(): void { wp_clear_scheduled_hook(self::CRON); delete_option(self::LOCK); }

    public static function editor(): bool { return current_user_can('edit_others_posts') && current_user_can('edit_posts'); }
    private static function guard(string $nonce, bool $admin = false): void {
        if ($admin ? !current_user_can('manage_options') : !self::editor()) { wp_die('You do not have permission.'); }
        check_admin_referer($nonce);
    }
    private static function redirect(string $notice, int $draft_id = 0): void {
        $args=['page'=>'opennewsroom','result'=>$notice];
        if (in_array($notice,['saved','invalid_settings'],true)) { $args['view']='sources'; }
        if ($notice==='drafted' && $draft_id>0) { $args['draft_id']=$draft_id; }
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php')));
        exit;
    }

    public static function feeds(string $text, bool $validate_network = true): array {
        $out=[];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (trim($line)==='') { continue; }
            $url=Core::canonical_url(trim($line));
            if ($url==='' || ($validate_network && !wp_http_validate_url($url))) { throw new \RuntimeException('Use public HTTP(S) feed URLs only.'); }
            $out[$url]=$url;
            if (count($out)>Editorial::MAX_FEEDS) { throw new \RuntimeException('Too many feeds configured.'); }
        }
        return array_values($out);
    }

    public static function save(): void {
        self::guard('opennewsroom_settings',true);
        try {
            $raw=wp_unslash($_POST);
            if (!is_string($raw['feeds']??null)) { throw new \RuntimeException('Invalid sources.'); }
            $feeds=self::feeds($raw['feeds']);
            $provider=sanitize_key(is_string($raw['provider']??null)?$raw['provider']:'none');
            $s=['feeds'=>implode("\n",$feeds),'scheduling'=>empty($raw['scheduling'])?0:1,
                'max_age'=>max(1,min(30,(int)($raw['max_age']??7))),
                'language'=>Core::clip(sanitize_text_field(is_string($raw['language']??null)?$raw['language']:'English'),40),
                'provider'=>in_array($provider,['none','openai','gemini'],true)?$provider:'none',
                'model'=>sanitize_text_field(is_string($raw['model']??null)?$raw['model']:''),
                'ai_limit'=>max(0,min(10,(int)($raw['ai_limit']??0)))];
            if ($s['model']!=='' && !preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$s['model'])) { throw new \RuntimeException('Invalid model identifier.'); }
            $token=self::lock();
            if (!$token) { self::redirect('busy'); }
            try {
            $previous=self::settings();
            update_option(self::SETTINGS,$s,false);
            if ($previous['feeds']!==$s['feeds']) {
                update_option(self::CURSOR,0,false);
                $health=(array)get_option(self::HEALTH,[]);
                update_option(self::HEALTH,array_intersect_key($health,array_flip($feeds)),false);
            }
            if ($s['scheduling'] && $feeds) {
                if (!wp_next_scheduled(self::CRON)) { wp_schedule_event(time()+60,'hourly',self::CRON); }
            } else { wp_clear_scheduled_hook(self::CRON); }
            } finally { self::unlock($token); }
        } catch (\RuntimeException $e) { self::redirect('invalid_settings'); }
        self::redirect('saved');
    }

    /** Atomic option creation plus compare-and-swap recovery of an abandoned lease. */
    private static function lock(): string {
        $token=wp_generate_uuid4();
        $new=['token'=>$token,'until'=>time()+180];
        if (add_option(self::LOCK,$new,'','no')) { return $token; }
        $old=get_option(self::LOCK,[]);
        if (!empty($old['until']) && (int)$old['until']<time()) {
            global $wpdb;
            $changed=$wpdb->update($wpdb->options,['option_value'=>maybe_serialize($new)],
                ['option_name'=>self::LOCK,'option_value'=>maybe_serialize($old)],['%s'],['%s','%s']);
            wp_cache_delete(self::LOCK,'options');
            if ($changed===1) { return $token; }
        }
        return '';
    }
    private static function unlock(string $token): void {
        $old=get_option(self::LOCK,[]);
        if (($old['token']??'')!==$token) { return; }
        global $wpdb;
        $wpdb->delete($wpdb->options,['option_name'=>self::LOCK,'option_value'=>maybe_serialize($old)],['%s','%s']);
        wp_cache_delete(self::LOCK,'options');
        wp_cache_delete('notoptions','options');
    }

    private static function get(string $url, int $limit=750000, int $timeout=6) {
        if (!wp_http_validate_url($url)) { return new \WP_Error('url','Source URL is not safe for a server-side request.'); }
        $res=wp_safe_remote_get($url,['timeout'=>$timeout,'redirection'=>0,'limit_response_size'=>$limit,'user-agent'=>'OpenNewsroom/'.self::VERSION]);
        if (is_wp_error($res)) { return new \WP_Error('source_network','Source could not be reached.'); }
        $code=(int)wp_remote_retrieve_response_code($res);
        if ($code===429) { return new \WP_Error('rate_limit','Source rate limited the request.'); }
        if ($code!==200) { return new \WP_Error('source_http','Source returned HTTP '.$code.'. Redirects are deliberately disabled.'); }
        return wp_remote_retrieve_body($res);
    }

    public static function scan(): array {
        $token=self::lock();
        if (!$token) { return ['busy'=>true]; }
        $report=['at'=>time(),'new'=>0,'errors'=>[],'scanned'=>0,'successful'=>0,'deferred'=>0,'duplicates'=>0,'ignored_dates'=>0,'remaining'=>0];
        try {
            $s=self::settings();
            $queue=Editorial::normalize((array)get_option(self::QUEUE,[]));
            $health=(array)get_option(self::HEALTH,[]);
            $existing_titles=[];
            foreach (get_posts(['post_type'=>'post','post_status'=>['publish','draft','pending','future','private'],
                'posts_per_page'=>100,'orderby'=>'date','order'=>'DESC','no_found_rows'=>true,
                'update_post_meta_cache'=>false,'update_post_term_cache'=>false]) as $p) {
                $existing_titles[]=$p->post_title;
            }
            $feeds=self::feeds($s['feeds'],false);
            $cursor=(int)get_option(self::CURSOR,0);
            $deadline=microtime(true)+32;
            $incoming=[];
            foreach (Editorial::batch($feeds,$cursor) as $feed) {
                if (microtime(true)>$deadline-1) { $report['errors'][]='Scan time budget reached; remaining feeds will be checked in a later round.'; break; }
                $report['scanned']++;
                $source=['checked'=>time(),'state'=>'ok','items'=>0,'new'=>0,'error'=>''];
                $body=self::get($feed,750000,max(1,min(6,(int)($deadline-microtime(true)))));
                if (is_wp_error($body)) {
                    $source['state']='error'; $source['error']=$body->get_error_message();
                } else {
                    try {
                        $items=Core::parse_feed($body);
                        $source['items']=count($items);
                        $report['successful']++;
                        foreach ($items as $row) {
                            if ($row['published'] && ($row['published']<time()-(int)$s['max_age']*DAY_IN_SECONDS || $row['published']>time()+HOUR_IN_SECONDS)) { $report['ignored_dates']++; continue; }
                            $id=Core::fingerprint($row['url']);
                            if (isset($queue[$id]) || isset($incoming[$id])) { $report['duplicates']++; continue; }
                            $max=0.0;
                            foreach ($existing_titles as $title) { $max=max($max,Core::token_overlap($title,$row['title'])); }
                            foreach (array_slice($queue,0,100,true) as $other) { $max=max($max,Core::token_overlap($other['title'],$row['title'])); }
                            foreach (array_slice($incoming,0,100,true) as $other) { $max=max($max,Core::token_overlap($other['title'],$row['title'])); }
                            $incoming[$id]=array_merge($row,['feed'=>$feed,'found'=>time(),'status'=>'new','similarity'=>$max,'post_id'=>0,
                                'priority'=>'normal','note'=>'','updated'=>0,'reviewer'=>0]);
                        }
                    } catch (\RuntimeException $e) { $source['state']='error'; $source['error']=$e->getMessage(); }
                }
                if ($source['state']==='error') { $report['errors'][]=$feed.' : '.$source['error']; }
                $health[$feed]=$source;
            }
            $merged=Editorial::merge($queue,$incoming);
            $report['new']=$merged['added']; $report['deferred']=$merged['deferred'];
            $report['remaining']=max(0,count($feeds)-$report['scanned']);
            foreach ($incoming as $id=>$row) {
                if (isset($merged['queue'][$id])) { $health[$row['feed']]['new']++; }
            }
            update_option(self::QUEUE,$merged['queue'],false);
            update_option(self::HEALTH,array_intersect_key($health,array_flip($feeds)),false);
            update_option(self::CURSOR,$feeds ? ($cursor+$report['scanned'])%count($feeds) : 0,false);
        } catch (\RuntimeException $e) { $report['errors'][]=$e->getMessage(); }
        finally {
            $report['duration']=max(0,time()-$report['at']);
            $history=(array)get_option(self::HISTORY,[]);
            array_unshift($history,$report);
            update_option(self::HISTORY,array_slice($history,0,Editorial::HISTORY_SIZE),false);
            update_option(self::STATUS,$report,false);
            self::unlock($token);
        }
        return $report;
    }

    public static function form(string $do, string $id, string $label, bool $primary=false): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block;margin:2px">';
        echo '<input type="hidden" name="action" value="opennewsroom_action"><input type="hidden" name="do" value="'.esc_attr($do).'"><input type="hidden" name="id" value="'.esc_attr($id).'">';
        wp_nonce_field('opennewsroom_action_'.$do.'_'.$id);
        echo '<button class="button'.($primary?' button-primary':'').'">'.esc_html($label).'</button></form>';
    }

    public static function action(): void {
        $do=sanitize_key(is_string($_POST['do']??null)?wp_unslash($_POST['do']):'');
        $id=sanitize_key(is_string($_POST['id']??null)?wp_unslash($_POST['id']):'');
        self::guard('opennewsroom_action_'.$do.'_'.$id);
        if ($do==='scan') { $r=self::scan(); self::redirect(empty($r['busy'])?'scanned':'busy'); }
        if (!in_array($do,['draft','ai','dismiss','restore','review','reopen','note'],true) || !preg_match('/^[a-f0-9]{64}$/D',$id)) { self::redirect('invalid'); }
        $token=self::lock();
        if (!$token) { self::redirect('busy'); }
        $result='invalid';
        try {
            $q=Editorial::normalize((array)get_option(self::QUEUE,[]));
            if (!isset($q[$id])) { throw new \RuntimeException('Missing item.'); }
            $row=$q[$id];
            if (in_array($do,['review','reopen','dismiss','restore'],true)) {
                $q[$id]=Editorial::transition($row,$do,get_current_user_id(),time());
                $result='updated';
            } elseif ($do==='note' && Editorial::active($row)) {
                $note=is_string($_POST['note']??null)?wp_unslash($_POST['note']):'';
                $priority=is_string($_POST['priority']??null)?sanitize_key(wp_unslash($_POST['priority'])):'normal';
                $q[$id]['note']=Core::clip(sanitize_textarea_field($note),1000);
                $q[$id]['priority']=$priority==='high'?'high':'normal';
                $q[$id]['updated']=time(); $result='note_saved';
            } elseif (in_array($do,['draft','ai'],true) && Editorial::active($row)) {
                $post=self::make_draft($id,$row,$do==='ai');
                if (is_wp_error($post)) {
                    $result=$post->get_error_code();
                } else {
                    $q[$id]['status']='draft'; $q[$id]['post_id']=$post;
                    $q[$id]['updated']=time(); $q[$id]['reviewer']=0; $result='drafted';
                }
            }
            update_option(self::QUEUE,$q,false);
        } catch (\RuntimeException $e) { $result='invalid'; }
        finally { self::unlock($token); }
        self::redirect($result, $result==='drafted' ? (int)$post : 0);
    }

    private static function make_draft(string $id,array $row,bool $ai) {
        $existing=get_posts(['post_type'=>'post','post_status'=>['publish','draft','pending','future','private','trash'],'posts_per_page'=>1,'fields'=>'ids',
            'meta_key'=>'_opennewsroom_fingerprint','meta_value'=>$id]);
        if ($existing) {
            if (get_post_status($existing[0])==='trash') { return new \WP_Error('trashed','A matching post is in Trash.'); }
            if (!current_user_can('edit_post',(int)$existing[0])) { return new \WP_Error('existing_post','A matching post already exists.'); }
            return (int)$existing[0];
        }
        $title=$row['title']; $excerpt=''; $body='<p>'.esc_html('Editorial draft: open the original source, verify the facts and write your own report.').'</p>';
        $evidence=[]; $limitations='';
        if ($ai) {
            $s=self::settings();
            if (!(int)$s['ai_limit'] || !Providers::configured($s['provider'],$s['model'])) { return new \WP_Error('ai_disabled','AI is not configured.'); }
            if (!in_array($row['feed'],self::feeds($s['feeds'],false),true) || !Core::same_origin($row['feed'],$row['url'])) { return new \WP_Error('source_scope','Article is outside the configured feed origin.'); }
            $daily=(array)get_option(self::USAGE,[]);
            $day=wp_date('Y-m-d'); $count=($daily['day']??'')===$day?(int)($daily['count']??0):0;
            if ($count>=(int)$s['ai_limit']) { return new \WP_Error('budget','Daily request limit reached.'); }
            $raw=self::get($row['url'],600000);
            if (is_wp_error($raw)) { return new \WP_Error('source_failed','Article fetch failed.'); }
            $plain=Core::clip(Core::plain(wp_strip_all_tags(preg_replace('~<(script|style|head|nav|footer)\b[^>]*>.*?</\\1>~is',' ',$raw)??'',true)),12000);
            if (strlen($plain)<250) { return new \WP_Error('insufficient','Not enough source text.'); }
            // Reserve even unsuccessful requests; no retries or background model calls.
            update_option(self::USAGE,['day'=>$day,'count'=>$count+1],false);
            $prompt=Core::prompt($s['language'],$row['title'],$plain,$row['published']?gmdate('c',$row['published']):'unknown');
            $data=Providers::draft($s['provider'],$s['model'],$prompt);
            if (is_wp_error($data)) { return new \WP_Error('ai_failed','Provider request failed.'); }
            if (($data['decision']??'')==='hold') { return new \WP_Error('ai_hold','The model held this source for manual review.'); }
            try { $draft=Core::validate_draft($data,$plain); }
            catch (\RuntimeException $e) { return new \WP_Error('evidence_failed','Evidence validation failed.'); }
            $title=$draft['title']; $excerpt=$draft['excerpt']; $body='';
            foreach ($draft['paragraphs'] as $p) { $body.='<p>'.esc_html($p['text']).'</p>'; $evidence[]=$p['evidence']; }
            $limitations=$draft['limitations'];
        }
        $body.='<p>Source: <a href="'.esc_url($row['url']).'">'.esc_html($row['url']).'</a></p>';
        // No setting, cron task, or model response can select publish status.
        $post=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_title'=>wp_slash($title),
            'post_excerpt'=>wp_slash($excerpt),'post_content'=>wp_slash(wp_kses_post($body)),
            'post_author'=>get_current_user_id(),'meta_input'=>wp_slash(['_opennewsroom_fingerprint'=>$id,self::SOURCE_META=>$row['url'],
                '_opennewsroom_source_date'=>$row['published'],'_opennewsroom_review'=>['ai'=>$ai,'evidence'=>$evidence,'limitations'=>$limitations,'note'=>$row['note'],'feed'=>$row['feed']]])],true);
        return is_wp_error($post) || !$post ? new \WP_Error('insert_failed','WordPress could not create the draft.') : $post;
    }

    public static function menu(): void {
        add_menu_page('OpenNewsroom','OpenNewsroom','edit_others_posts','opennewsroom',[self::class,'page'],'dashicons-media-document',25);
    }
    public static function page(): void { Admin::page(); }

    public static function metabox(): void {
        add_meta_box('opennewsroom-review','OpenNewsroom evidence and review',[self::class,'review_box'],'post','side');
    }
    public static function review_box($post): void {
        $source=get_post_meta($post->ID,self::SOURCE_META,true);
        if (!$source) { echo '<p>Not created by OpenNewsroom.</p>'; return; }
        if (!current_user_can('edit_post',$post->ID)) { return; }
        $r=(array)get_post_meta($post->ID,'_opennewsroom_review',true);
        echo '<p><a target="_blank" rel="noopener noreferrer" href="'.esc_url($source).'">Open source</a></p><p>Before publishing, independently verify all claims, dates, attribution, permissions and privacy. A matching evidence fragment does not prove a claim is true.</p>';
        if (!empty($r['note'])) { echo '<p><strong>Editorial note</strong></p><p>'.nl2br(esc_html($r['note'])).'</p>'; }
        if (!empty($r['ai'])) { echo '<p><strong>AI-assisted draft</strong></p><p>'.esc_html($r['limitations']??'').'</p>';
            foreach ((array)($r['evidence']??[]) as $quote) { echo '<p>'.esc_html($quote).'</p>'; }
        }
    }
}
