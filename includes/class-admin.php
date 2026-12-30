<?php
namespace OpenNewsroom;

if (!defined('ABSPATH')) { exit; }

/** Accessible, server-rendered newsroom dashboard. No remote scripts or analytics. */
final class Admin {
    public static function assets(string $hook): void {
        if ($hook==='toplevel_page_opennewsroom') {
            wp_enqueue_style('opennewsroom-admin',plugins_url('assets/admin.css',dirname(__DIR__).'/opennewsroom.php'),[],Plugin::VERSION);
        }
    }

    private static function param(string $name,string $default=''): string {
        return is_string($_GET[$name]??null) ? sanitize_text_field(wp_unslash($_GET[$name])) : $default;
    }

    private static function url(array $query=[]): string {
        return add_query_arg(array_merge(['page'=>'opennewsroom'],$query),admin_url('admin.php'));
    }

    private static function date($value): string {
        return $value ? wp_date('Y-m-d H:i',(int)$value) : 'Not available';
    }

    private static function badge(string $label,string $class='neutral'): void {
        echo '<span class="onr-badge onr-'.esc_attr($class).'">'.esc_html($label).'</span>';
    }

    private static function notice(): void {
        $messages=[
            'saved'=>'Settings saved.','scanned'=>'Scan finished. See the latest report.',
            'busy'=>'Another editorial operation is in progress. Try again later.',
            'drafted'=>'Draft created or linked. Continue reviewing it in WordPress.',
            'updated'=>'Review status updated.','note_saved'=>'Editorial note and priority saved.',
            'invalid_settings'=>'Settings were rejected. Use up to twelve valid public feed URLs and a valid model identifier.',
            'invalid'=>'The item or operation is invalid. Refresh the dashboard and try again.',
            'ai_disabled'=>'AI drafting is not configured.','source_scope'=>'The article is outside the configured feed origin; review it manually.',
            'source_failed'=>'Source fetch failed.','insufficient'=>'Not enough readable source text.','budget'=>'Daily AI request limit reached.',
            'ai_failed'=>'AI request failed; no draft was created.','ai_hold'=>'The model returned a hold decision. Continue manual review.',
            'evidence_failed'=>'Evidence format validation failed; no draft was created.',
            'trashed'=>'A matching post is in Trash. Review or restore the existing post instead of creating a duplicate.',
            'existing_post'=>'A matching post already exists.','insert_failed'=>'WordPress could not create the draft.'
        ];
        $result=sanitize_key(self::param('result'));
        if (isset($messages[$result])) {
            $ok=in_array($result,['saved','scanned','drafted','updated','note_saved'],true);
            echo '<div class="notice notice-'.($ok?'success':'warning').' is-dismissible"><p>'.esc_html($messages[$result]);
            $draft_id=absint(self::param('draft_id'));
            if ($result==='drafted' && $draft_id && current_user_can('edit_post',$draft_id)
                && get_post_meta($draft_id,Plugin::SOURCE_META,true)) {
                $link=get_edit_post_link($draft_id,'raw');
                if ($link) { echo ' <a href="'.esc_url($link).'">Open post</a>'; }
            }
            echo '</p></div>';
        }
    }

    public static function page(): void {
        if (!Plugin::editor()) { return; }
        $s=Plugin::settings();
        $q=Editorial::normalize((array)get_option(Plugin::QUEUE,[]));
        $report=(array)get_option(Plugin::STATUS,[]);
        $health=(array)get_option(Plugin::HEALTH,[]);
        $view=sanitize_key(self::param('view','queue'));
        if (!in_array($view,['queue','sources','history'],true)) { $view='queue'; }
        try { $feeds=Plugin::feeds($s['feeds'],false); } catch (\RuntimeException $e) { $feeds=[]; }
        echo '<div class="wrap onr"><div class="onr-title"><div><h1>OpenNewsroom</h1><p class="description">Source monitoring and editorial review for WordPress.</p></div>';
        if ($feeds) {
            Plugin::form('scan','','Scan next sources',true);
        } elseif (current_user_can('manage_options')) {
            echo '<a class="button button-primary" href="'.esc_url(self::url(['view'=>'sources'])).'#onr-feeds">Add your first source</a>';
        }
        echo '</div>';
        self::notice();
        echo '<nav class="nav-tab-wrapper" aria-label="OpenNewsroom navigation">';
        foreach (['queue'=>'Editorial desk','sources'=>'Sources &amp; settings','history'=>'Scan history'] as $key=>$label) {
            echo '<a class="nav-tab'.($key===$view?' nav-tab-active':'').'" '.($key===$view?'aria-current="page"':'').' href="'.esc_url(self::url(['view'=>$key])).'">'.$label.'</a>';
        }
        echo '</nav>';
        if ($view==='sources') { self::source_page($s,$feeds,$health); }
        elseif ($view==='history') { self::history($report); }
        else { self::desk($s,$q,$report,$feeds,$health); }
        echo '<p class="description onr-footer">OpenNewsroom '.esc_html(Plugin::VERSION).' · Drafts only · No telemetry</p></div>';
    }

    private static function cards(array $q,array $feeds,array $health): void {
        $counts=Editorial::counts($q);
        $healthy=0;
        foreach ($feeds as $feed) { if (($health[$feed]['state']??'')==='ok') { $healthy++; } }
        $cards=[
            ['New tips',$counts['new'],'new'],['In review',$counts['reviewing'],'reviewing'],
            ['High priority',$counts['high'],'high'],['Drafts linked',$counts['draft'],'draft'],
            ['Sources healthy',$healthy.' / '.count($feeds),'sources']
        ];
        echo '<div class="onr-cards">';
        foreach ($cards as $card) {
            $url=$card[2]==='sources'?self::url(['view'=>'sources']):self::url($card[2]==='high'?['priority'=>'high']:['status'=>$card[2]]);
            echo '<a class="onr-stat" href="'.esc_url($url).'"><span>'.esc_html($card[0]).'</span><strong>'.esc_html((string)$card[1]).'</strong></a>';
        }
        echo '</div>';
    }

    private static function scan_summary(array $r,int $feed_count): void {
        echo '<section class="onr-panel onr-summary"><div><h2>Latest scan</h2>';
        if (empty($r['at'])) { echo '<p>No scan yet. Configure sources and start a scan.</p>'; }
        else {
            echo '<p>'.esc_html(self::date($r['at'])).' · '.esc_html((string)($r['scanned']??0)).' sources checked · '.esc_html((string)($r['new']??0)).' new tips';
            if (isset($r['successful'])) { echo ' · '.esc_html((string)$r['successful']).' succeeded'; }
            echo '</p>';
            if (!empty($r['deferred'])) { echo '<p class="onr-alert">'.esc_html((string)$r['deferred']).' tips deferred because the queue is full. Review or dismiss existing tips to make room.</p>'; }
            if (!empty($r['remaining'])) { echo '<p class="description">Sources are checked in batches; another scan continues with the next sources.</p>'; }
            if (!empty($r['errors'])) { echo '<p class="onr-alert">'.esc_html((string)count($r['errors'])).' scan warnings. See source health and scan history.</p>'; }
        }
        if (!$feed_count && current_user_can('manage_options')) { echo '<p><a href="'.esc_url(self::url(['view'=>'sources'])).'">Set up sources</a></p>'; }
        echo '</div><a class="button" href="'.esc_url(self::url(['view'=>'history'])).'">View history</a></section>';
    }

    private static function desk(array $s,array $q,array $report,array $feeds,array $health): void {
        if (!$q && !$feeds) {
            echo '<section class="onr-panel onr-start"><h2>Bring your first story into WordPress</h2>';
            if (current_user_can('manage_options')) {
                echo '<ol><li>Add a public RSS or Atom feed you have permission to monitor. Save settings.</li>';
            } else {
                echo '<ol><li>Ask a site administrator to add a public RSS or Atom feed.</li>';
            }
            echo '<li>Choose <strong>Scan next sources</strong> to collect headlines.</li>';
            echo '<li>Open a headline, check the original and choose <strong>Create draft</strong> to start writing.</li></ol>';
            echo '<p class="description">No AI account required. You decide what to publish.</p></section>';
            return;
        }
        self::cards($q,$feeds,$health);
        self::scan_summary($report,count($feeds));
        $status=sanitize_key(self::param('status','active'));
        $statuses=['active'=>'Open tips','all'=>'All statuses','new'=>'New','reviewing'=>'In review','draft'=>'Drafts linked','dismissed'=>'Dismissed'];
        if (!isset($statuses[$status])) { $status='active'; }
        $search=Core::clip(self::param('q'),100);
        $feed_id=self::param('feed');
        $feed='';
        $available=$feeds;
        foreach ($q as $row) { if ($row['feed']!=='' && !in_array($row['feed'],$available,true)) { $available[]=$row['feed']; } }
        foreach ($available as $f) { if (hash('sha256',$f)===$feed_id) { $feed=$f; break; } }
        $priority=self::param('priority')==='high'?'high':'all';
        $filtered=Editorial::filter($q,$status,$search,$feed,$priority);
        $count=count($filtered); $pages=max(1,(int)ceil($count/Editorial::PAGE_SIZE));
        $page=max(1,min($pages,absint(self::param('pg','1'))));
        $ai=(int)$s['ai_limit'] && Providers::configured($s['provider'],$s['model']);
        echo '<section class="onr-panel"><h2>Editorial queue</h2>';
        echo '<form method="get" class="onr-filters"><input type="hidden" name="page" value="opennewsroom">';
        echo '<label>Search <input type="search" name="q" value="'.esc_attr($search).'" placeholder="Headline or note"></label>';
        echo '<label>Status <select name="status">';
        foreach ($statuses as $v=>$label) { echo '<option value="'.esc_attr($v).'" '.selected($status,$v,false).'>'.esc_html($label).'</option>'; }
        echo '</select></label><label>Source <select name="feed"><option value="">All sources</option>';
        foreach ($available as $f) { echo '<option value="'.esc_attr(hash('sha256',$f)).'" '.selected($feed,$f,false).'>'.esc_html(Core::clip($f,75)).'</option>'; }
        echo '</select></label><label>Priority <select name="priority"><option value="all">Any</option><option value="high" '.selected($priority,'high',false).'>High</option></select></label>';
        echo '<button class="button">Filter</button> <a href="'.esc_url(self::url()).'">Reset</a></form>';
        echo '<p class="description">'.esc_html((string)$count).' matching tips. Feed dates are hints; similarity warnings require manual review.</p>';
        if ($ai) { echo '<p class="description">AI-assisted draft sends readable source text to the configured provider and can incur charges. Verify your permission before requesting a draft.</p>'; }
        if (!$count) {
            echo '<div class="onr-empty"><h3>No matching tips</h3><p>'.($q?'Try another filter.':'Check source health and the date window, then scan again.').'</p></div>';
        }
        foreach (array_slice($filtered,($page-1)*Editorial::PAGE_SIZE,Editorial::PAGE_SIZE,true) as $id=>$row) {
            self::item($id,$row,$ai);
        }
        if ($pages>1) {
            $args=['status'=>$status,'q'=>$search,'feed'=>$feed!==''?hash('sha256',$feed):'','priority'=>$priority];
            echo '<nav class="onr-pagination" aria-label="Queue pagination">';
            if ($page>1) { echo '<a class="button" href="'.esc_url(self::url(array_merge($args,['pg'=>$page-1]))).'">Previous</a>'; }
            echo '<span>Page '.esc_html((string)$page).' of '.esc_html((string)$pages).'</span>';
            if ($page<$pages) { echo '<a class="button" href="'.esc_url(self::url(array_merge($args,['pg'=>$page+1]))).'">Next</a>'; }
            echo '</nav>';
        }
        echo '</section>';
    }

    private static function item(string $id,array $row,bool $ai): void {
        $labels=['new'=>'New','reviewing'=>'In review','draft'=>'Draft linked','dismissed'=>'Dismissed'];
        echo '<article class="onr-item"><div class="onr-item-main"><div class="onr-item-labels">';
        self::badge($labels[$row['status']],$row['status']==='reviewing'?'in-review':($row['status']==='draft'?'good':'neutral'));
        if ($row['priority']==='high') { self::badge('High priority','warning'); }
        if ($row['similarity']>=0.65) { self::badge('Possible duplicate','warning'); }
        echo '</div><h3><a target="_blank" rel="noopener noreferrer" href="'.esc_url($row['url']).'">'.esc_html($row['title']).'</a></h3>';
        $host=wp_parse_url($row['feed'],PHP_URL_HOST) ?: 'Source';
        echo '<p class="description">'.esc_html($host).' · Feed date: '.esc_html(self::date($row['published'])).' · Found: '.esc_html(self::date($row['found'])).'</p>';
        if ($row['status']==='reviewing' && $row['reviewer']) {
            $user=get_userdata((int)$row['reviewer']);
            echo '<p class="description">Review started by '.esc_html($user?$user->display_name:'an editor').'.</p>';
        }
        if ($row['note']!=='') { echo '<p class="onr-note">'.nl2br(esc_html($row['note'])).'</p>'; }
        echo '</div><div class="onr-actions">';
        if (Editorial::active($row)) {
            Plugin::form('draft',$id,'Create draft',true);
            if ($ai) { Plugin::form('ai',$id,'AI-assisted draft'); }
            Plugin::form($row['status']==='new'?'review':'reopen',$id,$row['status']==='new'?'Start review':'Return to new');
            Plugin::form('dismiss',$id,'Dismiss');
            echo '<details class="onr-edit-note"><summary>Edit note or priority</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            echo '<input type="hidden" name="action" value="opennewsroom_action"><input type="hidden" name="do" value="note"><input type="hidden" name="id" value="'.esc_attr($id).'">';
            wp_nonce_field('opennewsroom_action_note_'.$id);
            echo '<label>Private editorial note<textarea name="note" rows="3" maxlength="1000">'.esc_textarea($row['note']).'</textarea></label>';
            echo '<label>Priority <select name="priority"><option value="normal">Normal</option><option value="high" '.selected($row['priority'],'high',false).'>High</option></select></label> <button class="button">Save note</button></form></details>';
        } elseif ($row['status']==='dismissed') {
            Plugin::form('restore',$id,'Restore');
        } elseif ($row['post_id'] && current_user_can('edit_post',(int)$row['post_id'])) {
            $link=get_edit_post_link((int)$row['post_id']);
            if ($link) { echo '<a class="button button-primary" href="'.esc_url($link).'">Open post</a>'; }
            else { echo '<span class="description">Post unavailable</span>'; }
        }
        echo '</div></article>';
    }

    private static function source_page(array $s,array $feeds,array $health): void {
        echo '<section class="onr-panel"><h2>Source health</h2><p class="description">A successful check means the feed was reachable and readable, not that its reporting has been verified.</p>';
        if (!$feeds) { echo '<p>No configured sources.</p>'; }
        foreach ($feeds as $feed) {
            $source=$health[$feed]??[];
            echo '<div class="onr-source"><div><strong>'.esc_html($feed).'</strong><p class="description">Last checked: '.esc_html(self::date($source['checked']??0));
            if (isset($source['items'])) { echo ' · '.esc_html((string)$source['items']).' parsed items · '.esc_html((string)$source['new']).' new'; }
            echo '</p>';
            if (!empty($source['error'])) { echo '<p class="onr-alert">'.esc_html($source['error']).'</p>'; }
            echo '</div>';
            $state=$source['state']??'unknown';
            self::badge($state==='ok'?'Reachable':($state==='error'?'Check failed':'Not checked'),$state==='ok'?'good':($state==='error'?'warning':'neutral'));
            echo '</div>';
        }
        echo '</section>';
        if (!current_user_can('manage_options')) { echo '<p>Only site administrators can change source and AI settings.</p>'; return; }
        echo '<section class="onr-panel"><h2>Source configuration</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="opennewsroom_settings">'; wp_nonce_field('opennewsroom_settings');
        echo '<p><label for="onr-feeds">Public RSS or Atom URLs (one per line, up to 12)</label></p><textarea id="onr-feeds" class="large-text" name="feeds" rows="6" placeholder="https://example.org/news/feed/">'.esc_textarea($s['feeds']).'</textarea>';
        echo '<p class="description">Use sources you have permission to monitor. Do not include authentication tokens or private URLs. Up to six sources are checked per scan, in rotation.</p>';
        echo '<p><label><input type="checkbox" name="scheduling" value="1" '.checked($s['scheduling'],1,false).'> Scan hourly via WP-Cron</label></p>';
        $next=wp_next_scheduled(Plugin::CRON);
        echo '<p class="description">Next scheduled scan: '.esc_html(self::date($next)).'. WP-Cron timing depends on site traffic.</p>';
        echo '<p><label>Maximum known publication age (days) <input type="number" name="max_age" min="1" max="30" value="'.esc_attr($s['max_age']).'"></label></p>';
        echo '<hr><h2>Optional AI drafting</h2><p>AI is disabled by default. When an editor explicitly requests an AI draft, the selected provider receives readable source content. Only use material you are authorized to send.</p>';
        echo '<p><label>Provider <select name="provider">';
        foreach (['none'=>'Disabled','openai'=>'OpenAI','gemini'=>'Gemini'] as $v=>$label) { echo '<option value="'.esc_attr($v).'" '.selected($s['provider'],$v,false).'>'.esc_html($label).'</option>'; }
        echo '</select></label> <label>Model <input name="model" maxlength="100" value="'.esc_attr($s['model']).'"></label> <label>Language <input name="language" maxlength="40" value="'.esc_attr($s['language']).'"></label></p>';
        echo '<p><label>Max requests per day <input type="number" min="0" max="10" name="ai_limit" value="'.esc_attr($s['ai_limit']).'"></label></p>';
        $ready=(int)$s['ai_limit'] && Providers::configured($s['provider'],$s['model']);
        self::badge($ready?'AI configured':'AI inactive',$ready?'good':'neutral');
        $usage=(array)get_option(Plugin::USAGE,[]);
        $used=($usage['day']??'')===wp_date('Y-m-d')?(int)($usage['count']??0):0;
        echo '<p class="description">Requests reserved today: '.esc_html((string)$used).'. Limits count requests, not money. Credentials must remain in server-side configuration; never put them in the URL or repository.</p>';
        submit_button('Save settings'); echo '</form></section>';
    }

    private static function history(array $report): void {
        $history=(array)get_option(Plugin::HISTORY,[]);
        if (!$history && !empty($report['at'])) { $history=[$report]; }
        echo '<section class="onr-panel"><h2>Recent scan history</h2><p class="description">The last 15 scan reports are stored locally.</p>';
        if (!$history) { echo '<p>No scans yet.</p>'; }
        foreach ($history as $r) {
            echo '<details class="onr-history"><summary><strong>'.esc_html(self::date($r['at']??0)).'</strong> · '.esc_html((string)($r['scanned']??0)).' attempted · '.esc_html((string)($r['new']??0)).' new · '.esc_html((string)count((array)($r['errors']??[]))).' warnings</summary>';
            if (isset($r['duration'])) {
                echo '<p>'.esc_html((string)$r['duration']).' seconds · '.esc_html((string)($r['successful']??0)).' successful · '.esc_html((string)($r['duplicates']??0)).' previously seen · '.esc_html((string)($r['ignored_dates']??0)).' outside date window · '.esc_html((string)($r['deferred']??0)).' deferred</p>';
            }
            foreach ((array)($r['errors']??[]) as $err) { echo '<p class="onr-alert">'.esc_html($err).'</p>'; }
            echo '</details>';
        }
        echo '</section>';
    }
}
