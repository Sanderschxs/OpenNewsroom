<?php
/** Disposable WordPress Playground fixture. Never included in the plugin ZIP. */
if (!defined('ONR_DISPOSABLE_DEMO') || !ONR_DISPOSABLE_DEMO) { exit; }

use OpenNewsroom\Core;
use OpenNewsroom\Editorial;
use OpenNewsroom\Plugin;

if (get_option(Plugin::QUEUE,[]) || Plugin::settings()['feeds']!=='') {
    throw new RuntimeException('Start with an empty demo site.');
}
$stories=[
    ['River crossing to close for weekend repairs','The footbridge closes on Saturday for resurfacing. The notice gives no reopening time.','Check whether the cycle path stays open.'],
    ['Library adds a Thursday evening session','The library will trial longer opening hours on Thursdays for one month.',''],
    ['Market moves to the station square','Market stalls will move while the old square is being repaved.','']
];
$sample=[];
foreach ($stories as $index=>$story) {
    [$headline,$body,$note]=$story;
    $page=wp_insert_post([
        'post_title'=>$headline, 'post_type'=>'page', 'post_status'=>'private',
        'post_content'=>'Fictional source for the OpenNewsroom demo. '.$body
    ],true);
    if (is_wp_error($page)) { throw new RuntimeException('Could not create a sample source.'); }
    $link=get_permalink($page);
    $sample[Core::fingerprint($link)]=[
        'title'=>$headline,'url'=>$link,'feed'=>home_url('/sample-feed/'),
        'found'=>time()-$index*600,'published'=>time()-($index+1)*3600,
        'priority'=>$index===0?'high':'normal','note'=>$note
    ];
}
update_option(Plugin::QUEUE,Editorial::normalize($sample),false);
