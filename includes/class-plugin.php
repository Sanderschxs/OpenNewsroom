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

    public static function boot(): void {
        add_action('admin_menu', [self::class,'menu']);
        add_action('admin_post_opennewsroom_settings', [self::class,'save']);
        add_action('admin_post_opennewsroom_action', [self::class,'action']);
        add_action(self::CRON, [self::class,'scan']);
        add_action('add_meta_boxes', [self::class,'metabox']);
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

    private static function editor(): bool { return current_user_can('edit_others_posts') && current_user_can('edit_posts'); }
    private static function guard(string $nonce, bool $admin = false): void {
        if ($admin ? !current_user_can('manage_options') : !self::editor()) { wp_die('You do not have permission.'); }
        check_admin_referer($nonce);
    }
    private static function redirect(string $notice): void {
        wp_safe_redirect(add_query_arg(['page'=>'opennewsroom','result'=>$notice],admin_url('admin.php')));
        exit;
    }

    private static function feeds(string $text): array {
        $out=[];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (trim($line)==='') { continue; }
            $url=Core::canonical_url(trim($line));
            if ($url==='' || !wp_http_validate_url($url)) { throw new \RuntimeException('Use public HTTP(S) feed URLs only.'); }
            $out[$url]=$url;
            if (count($out)>5) { throw new \RuntimeException('A maximum of five feeds may be configured.'); }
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
            update_option(self::SETTINGS,$s,false);
            if ($s['scheduling'] && $feeds) {
                if (!wp_next_scheduled(self::CRON)) { wp_schedule_event(time()+60,'hourly',self::CRON); }
            } else { wp_clear_scheduled_hook(self::CRON); }
        } catch (\RuntimeException $e) { self::redirect('invalid_settings'); }
        self::redirect('saved');
    }

    /** A bounded lease prevents simultaneous manual and scheduled scans/drafts. */
    private static function lock(): string {
        $token=wp_generate_uuid4();
        if (add_option(self::LOCK,['token'=>$token,'until'=>time()+180],'','no')) { return $token; }
        $old=get_option(self::LOCK,[]);
        if (!empty($old['until']) && (int)$old['until']<time()) {
            // Recover an abandoned lease. A live operation is bounded below the lease duration.
            delete_option(self::LOCK);
            if (add_option(self::LOCK,['token'=>$token,'until'=>time()+180],'','no')) { return $token; }
        }
        return '';
    }
    private static function unlock(string $token): void {
        if ((get_option(self::LOCK,[])['token']??'')===$token) { delete_option(self::LOCK); }
    }

    private static function get(string $url, int $limit=750000, int $timeout=6) {
        if (!wp_http_validate_url($url)) { return new \WP_Error('url','Source URL is not safe for a server-side request.'); }
        $res=wp_safe_remote_get($url,['timeout'=>$timeout,'redirection'=>0,'limit_response_size'=>$limit,'user-agent'=>'OpenNewsroom/0.1']);
        if (is_wp_error($res)) { return new \WP_Error('source_network','Source could not be reached.'); }
        $code=(int)wp_remote_retrieve_response_code($res);
        if ($code===429) { return new \WP_Error('rate_limit','Source rate limited the request.'); }
        if ($code!==200) { return new \WP_Error('source_http','Source returned HTTP '.$code.'. Redirects are deliberately disabled.'); }
        return wp_remote_retrieve_body($res);
    }

    public static function scan(): array {
        $token=self::lock();
        if (!$token) { return ['busy'=>true]; }
        $report=['at'=>time(),'new'=>0,'errors'=>[],'scanned'=>0];
        try {
            $s=self::settings();
            $queue=(array)get_option(self::QUEUE,[]);
            $existing_titles=[];
            foreach (get_posts(['post_type'=>'post','post_status'=>['publish','draft','pending','future','private'],
                'posts_per_page'=>100,'orderby'=>'date','order'=>'DESC','no_found_rows'=>true,
                'update_post_meta_cache'=>false,'update_post_term_cache'=>false]) as $p) {
                $existing_titles[]=$p->post_title;
            }
            $deadline=microtime(true)+32;
            foreach (self::feeds($s['feeds']) as $feed) {
                if (microtime(true)>$deadline-1) { $report['errors'][]='Scan time budget reached; remaining feeds were not checked.'; break; }
                $report['scanned']++;
                $body=self::get($feed,750000,max(1,min(6,(int)($deadline-microtime(true)))));
                if (is_wp_error($body)) { $report['errors'][]=$feed.' : '.$body->get_error_message(); continue; }
                try { $items=Core::parse_feed($body); }
                catch (\RuntimeException $e) { $report['errors'][]=$feed.' : '.$e->getMessage(); continue; }
                foreach ($items as $row) {
                    if ($row['published'] && ($row['published']<time()-$s['max_age']*DAY_IN_SECONDS || $row['published']>time()+HOUR_IN_SECONDS)) { continue; }
                    $id=Core::fingerprint($row['url']);
                    if (isset($queue[$id])) { continue; }
                    $max=0.0;
                    foreach ($existing_titles as $title) { $max=max($max,Core::token_overlap($title,$row['title'])); }
                    foreach (array_slice($queue,0,100,true) as $other) { $max=max($max,Core::token_overlap($other['title'],$row['title'])); }
                    $queue[$id]=array_merge($row,['feed'=>$feed,'found'=>time(),'status'=>'new','similarity'=>$max,'post_id'=>0]);
                    $report['new']++;
                }
            }
            uasort($queue,static function($a,$b){ return ($b['found']??0)<=>($a['found']??0); });
            // Keep storage bounded including closed items and duplicate history.
            update_option(self::QUEUE,array_slice($queue,0,300,true),false);
        } catch (\RuntimeException $e) { $report['errors'][]=$e->getMessage(); }
        finally { update_option(self::STATUS,$report,false); self::unlock($token); }
        return $report;
    }

    private static function form(string $do, string $id, string $label, bool $primary=false): void {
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
        if (!in_array($do,['draft','ai','dismiss','restore'],true) || !preg_match('/^[a-f0-9]{64}$/D',$id)) { self::redirect('invalid'); }
        $token=self::lock();
        if (!$token) { self::redirect('busy'); }
        $result='invalid';
        try {
            $q=(array)get_option(self::QUEUE,[]);
            if (!isset($q[$id])) { throw new \RuntimeException('Missing item.'); }
            $row=$q[$id];
            if ($do==='dismiss' && $row['status']==='new') { $q[$id]['status']='dismissed'; $result='dismissed'; }
            elseif ($do==='restore' && $row['status']==='dismissed') { $q[$id]['status']='new'; $result='restored'; }
            elseif (in_array($do,['draft','ai'],true) && $row['status']==='new') {
                $post=self::make_draft($id,$row,$do==='ai');
                if (is_wp_error($post)) {
                    // Only safe, internally generated error codes are shown to editors.
                    $result=$post->get_error_code();
                } else { $q[$id]['status']='draft'; $q[$id]['post_id']=$post; $result='drafted'; }
            }
            update_option(self::QUEUE,$q,false);
        } catch (\RuntimeException $e) { $result='invalid'; }
        finally { self::unlock($token); }
        self::redirect($result);
    }

    private static function make_draft(string $id,array $row,bool $ai) {
        $existing=get_posts(['post_type'=>'post','post_status'=>'any','posts_per_page'=>1,'fields'=>'ids',
            'meta_key'=>'_opennewsroom_fingerprint','meta_value'=>$id]);
        if ($existing) { return (int)$existing[0]; }
        $title=$row['title']; $excerpt=''; $body='<p>'.esc_html('Editorial draft: open the original source, verify the facts and write your own report.').'</p>';
        $evidence=[]; $limitations='';
        if ($ai) {
            $s=self::settings();
            if (!(int)$s['ai_limit'] || !Providers::configured($s['provider'],$s['model'])) { return new \WP_Error('ai_disabled','AI is not configured.'); }
            if (!Core::same_origin($row['feed'],$row['url'])) { return new \WP_Error('source_scope','Article is outside the configured feed origin.'); }
            $raw=self::get($row['url'],600000);
            if (is_wp_error($raw)) { return new \WP_Error('source_failed','Article fetch failed.'); }
            $plain=Core::clip(Core::plain(wp_strip_all_tags(preg_replace('~<(script|style|head|nav|footer)\b[^>]*>.*?</\\1>~is',' ',$raw)??'',true)),12000);
            if (strlen($plain)<250) { return new \WP_Error('insufficient','Not enough source text.'); }
            $daily=(array)get_option(self::USAGE,[]);
            $day=wp_date('Y-m-d'); $count=($daily['day']??'')===$day?(int)($daily['count']??0):0;
            if ($count>=(int)$s['ai_limit']) { return new \WP_Error('budget','Daily request limit reached.'); }
            // Reserve even unsuccessful requests; no retries or background model calls.
            update_option(self::USAGE,['day'=>$day,'count'=>$count+1],false);
            $prompt=Core::prompt($s['language'],$row['title'],$plain,$row['published']?gmdate('c',$row['published']):'unknown');
            $data=Providers::draft($s['provider'],$s['model'],$prompt);
            if (is_wp_error($data)) { return new \WP_Error('ai_failed','Provider request failed.'); }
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
            'post_author'=>get_current_user_id(),'meta_input'=>['_opennewsroom_fingerprint'=>$id,self::SOURCE_META=>$row['url'],
                '_opennewsroom_source_date'=>$row['published'],'_opennewsroom_review'=>['ai'=>$ai,'evidence'=>$evidence,'limitations'=>$limitations]]],true);
        return $post;
    }

    public static function menu(): void {
        add_menu_page('OpenNewsroom','OpenNewsroom','edit_others_posts','opennewsroom',[self::class,'page'],'dashicons-media-document',25);
    }
    public static function page(): void {
        if (!self::editor()) { return; }
        $s=self::settings(); $q=(array)get_option(self::QUEUE,[]); $report=(array)get_option(self::STATUS,[]);
        $result=sanitize_key(is_string($_GET['result']??null)?wp_unslash($_GET['result']):'');
        $messages=['saved'=>'Settings saved.','scanned'=>'Scan finished. See the report below.','busy'=>'Another editorial operation is in progress.',
            'drafted'=>'Draft created. Review and publish manually in WordPress.','dismissed'=>'Item dismissed.','restored'=>'Item restored.',
            'invalid_settings'=>'Settings were rejected. Use up to five valid public feed URLs.','invalid'=>'The item or operation is invalid.',
            'ai_disabled'=>'AI drafting is not configured.','source_scope'=>'The article is outside the feed origin; review it manually.',
            'source_failed'=>'Source fetch failed.','insufficient'=>'Not enough readable source text.','budget'=>'Daily AI request limit reached.',
            'ai_failed'=>'AI request failed; no draft was created.','evidence_failed'=>'Evidence format validation failed; no draft was created.'];
        echo '<div class="wrap"><h1>OpenNewsroom</h1><p>Monitor sources, review tips and create drafts. Nothing is published automatically.</p>';
        if (isset($messages[$result])) { echo '<div class="notice notice-info"><p>'.esc_html($messages[$result]).'</p></div>'; }
        if (current_user_can('manage_options')) {
            echo '<h2>Sources and settings</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            echo '<input type="hidden" name="action" value="opennewsroom_settings">'; wp_nonce_field('opennewsroom_settings');
            echo '<p><label>RSS or Atom feed URLs (one per line, up to 5)<br><textarea class="large-text" name="feeds" rows="4">'.esc_textarea($s['feeds']).'</textarea></label></p>';
            echo '<p><label><input type="checkbox" name="scheduling" value="1" '.checked($s['scheduling'],1,false).'> Scan hourly via WP-Cron</label></p>';
            echo '<p><label>Maximum known publication age (days) <input type="number" name="max_age" min="1" max="30" value="'.esc_attr($s['max_age']).'"></label></p>';
            echo '<h3>Optional AI draft assistant</h3><p>Only on an explicit editor action; article text is sent to the configured provider. Request limits are not a monetary spending cap. Keys must be configured server-side.</p>';
            echo '<p><label>Provider <select name="provider">';
            foreach (['none'=>'Disabled','openai'=>'OpenAI','gemini'=>'Gemini'] as $v=>$label) { echo '<option value="'.esc_attr($v).'" '.selected($s['provider'],$v,false).'>'.esc_html($label).'</option>'; }
            echo '</select></label> <label>Model <input name="model" value="'.esc_attr($s['model']).'"></label> <label>Language <input name="language" maxlength="40" value="'.esc_attr($s['language']).'"></label> <label>Max requests/day <input type="number" min="0" max="10" name="ai_limit" value="'.esc_attr($s['ai_limit']).'"></label></p>';
            submit_button('Save settings'); echo '</form>';
        }
        echo '<h2>Monitoring</h2>'; self::form('scan','','Scan now',true);
        if (!empty($report['at'])) {
            echo '<p>Last scan: '.esc_html(wp_date('Y-m-d H:i',$report['at'])).' | '.esc_html((string)$report['scanned']).' feeds attempted | '.esc_html((string)$report['new']).' new items.</p>';
            foreach ((array)($report['errors']??[]) as $err) { echo '<p>'.esc_html($err).'</p>'; }
        } else { echo '<p>No scan has run yet.</p>'; }
        echo '<h2>Editorial queue</h2><p>Publication dates come from feeds and are not independently verified. Similarity scores are hints, not duplicate decisions.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Source item</th><th>Feed date</th><th>Review status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($q as $id=>$row) {
            echo '<tr><td><strong>'.esc_html($row['title']).'</strong><br><a target="_blank" rel="noopener noreferrer" href="'.esc_url($row['url']).'">Open original source</a></td><td>'.esc_html($row['published']?wp_date('Y-m-d H:i',$row['published']):'Unknown').'</td>';
            echo '<td>'.esc_html($row['status']).($row['similarity']>=0.65?' | Possible duplicate':'').'</td><td>';
            if ($row['status']==='new') { self::form('draft',$id,'Create manual draft'); if ((int)$s['ai_limit'] && Providers::configured($s['provider'],$s['model'])) { self::form('ai',$id,'Generate AI draft'); } self::form('dismiss',$id,'Dismiss'); }
            elseif ($row['status']==='dismissed') { self::form('restore',$id,'Restore'); }
            elseif ($row['post_id'] && current_user_can('edit_post',(int)$row['post_id'])) { echo '<a href="'.esc_url(get_edit_post_link((int)$row['post_id'])).'">Edit post</a>'; }
            echo '</td></tr>';
        }
        if (!$q) { echo '<tr><td colspan="4">No items yet. Configure sources and run a scan.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    public static function metabox(): void {
        add_meta_box('opennewsroom-review','OpenNewsroom evidence and review',[self::class,'review_box'],'post','side');
    }
    public static function review_box($post): void {
        $source=get_post_meta($post->ID,self::SOURCE_META,true);
        if (!$source) { echo '<p>Not created by OpenNewsroom.</p>'; return; }
        $r=(array)get_post_meta($post->ID,'_opennewsroom_review',true);
        echo '<p><a target="_blank" rel="noopener noreferrer" href="'.esc_url($source).'">Open source</a></p><p>Before publishing, independently verify all claims, dates, attribution, permissions and privacy. A matching evidence fragment does not prove a claim is true.</p>';
        if (!empty($r['ai'])) { echo '<p><strong>AI-assisted draft</strong></p><p>'.esc_html($r['limitations']??'').'</p>';
            foreach ((array)($r['evidence']??[]) as $quote) { echo '<p>'.esc_html($quote).'</p>'; }
        }
    }
}
