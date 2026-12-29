<?php
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__.'/../includes/class-core.php';
use OpenNewsroom\Core;
require __DIR__.'/../includes/class-editorial.php';
use OpenNewsroom\Editorial;

function expect($condition,string $message):void {
    if (!$condition) { throw new RuntimeException($message); }
}
function rejects(callable $fn):void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new RuntimeException('Expected rejection');
}

expect(Core::canonical_url('https://Example.org/story?utm_source=x&a=1&a=2#headline')==='https://example.org/story?a=1&a=2','Tracking removal');
expect(Core::canonical_url('file:///etc/passwd')==='','Reject non-HTTP');
expect(Core::canonical_url('https://user:pass@example.org/')==='','Reject credentials');
expect(Core::canonical_url('https://example.org:8080/')==='','Reject unexpected port');
expect(Core::same_origin('https://example.org/feed','https://example.org/story'),'Same origin');
expect(!Core::same_origin('https://example.org/feed','http://example.org/story'),'Reject scheme change');
expect(!Core::same_origin('https://example.org/feed','https://other.example.org/story'),'Reject other host');
expect(Core::token_overlap('New local school opens','New local school opens')===1.0,'Identical titles');
expect(Core::token_overlap('Local school opens','Heavy snowfall tomorrow')===0.0,'Distinct titles');
expect(Core::fingerprint('https://example.org/a?utm_source=x')===Core::fingerprint('https://example.org/a'),'URL deduplication');
$rss='<?xml version="1.0"?><rss version="2.0"><channel><title>Test</title><link>https://example.org/</link><description>Test feed</description><item><title>A new library opens</title><link>https://example.org/library?utm_source=a</link><pubDate>Tue, 01 Dec 2026 10:00:00 GMT</pubDate></item></channel></rss>';
$items=Core::parse_feed($rss);
expect(count($items)===1 && $items[0]['url']==='https://example.org/library','RSS parsing');
$atom='<feed xmlns="http://www.w3.org/2005/Atom"><title>Tests</title><entry><title>Town hall opens</title><link rel="alternate" href="https://example.org/townhall"/><id>one</id><updated>2026-12-01T10:00:00Z</updated></entry></feed>';
expect(Core::parse_feed($atom)[0]['title']==='Town hall opens','Atom parsing');
rejects(static function(){Core::parse_feed('<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss>&x;</rss>');});
$source='The fictional library opens on Tuesday. Admission is free.';
$draft=['decision'=>'draft','title'=>'Library opening','excerpt'=>'Opening on Tuesday','limitations'=>'Check the date.','paragraphs'=>[['text'=>'Visitors can enter the new library on Tuesday.','evidence'=>'library opens on Tuesday']]];
expect(Core::validate_draft($draft,$source)['title']==='Library opening','Accept matching evidence');
$draft['paragraphs'][0]['evidence']='An invented clue';
rejects(static function()use($draft,$source){Core::validate_draft($draft,$source);});
rejects(static function(){Core::validate_draft(['decision'=>'hold'],'Source');});
expect(Core::canonical_url('https://Example.org:443/story#start')==='https://example.org/story','Default port normalization');
expect(Core::canonical_url('https://example.org:80/story')==='','Mismatched scheme and port');
expect(Core::canonical_url("https://example.org/a b")==='','Reject URL whitespace');
expect(Core::canonical_url("https://example.org/a\\b")==='','Reject backslashes');
expect(Core::parse_feed('<rss version="2.0"><channel><title>Empty</title></channel></rss>')===[],'Valid empty RSS feed');
$dc='<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><item><title>A source</title><link>https://example.org/a</link><dc:date>2026-12-01T10:00:00Z</dc:date></item></channel></rss>';
expect(Core::parse_feed($dc)[0]['published']===strtotime('2026-12-01T10:00:00Z'),'RSS date namespace');
$feeds=array_map(static function($i){return 'https://example.org/feed/'.$i;},range(0,11));
expect(Editorial::batch($feeds,0)===array_slice($feeds,0,6),'First six feeds');
expect(Editorial::batch($feeds,10)===[$feeds[10],$feeds[11],$feeds[0],$feeds[1],$feeds[2],$feeds[3]],'Feed rotation');
expect(Editorial::batch([],5)===[],'No feeds');
function test_row(string $title,string $slug,string $status='new',int $found=1,string $priority='normal'):array {
    return ['title'=>$title,'url'=>'https://example.org/'.$slug,'feed'=>'https://example.org/feed',
        'published'=>0,'found'=>$found,'updated'=>0,'status'=>$status,'post_id'=>0,'similarity'=>0.0,
        'priority'=>$priority,'note'=>'','reviewer'=>0];
}
$a=test_row('Local Library','library');$b=test_row('Weather briefing','weather','dismissed',2);
$c=test_row('High School','school','reviewing',3,'high');$d=test_row('New park','park','new',4);
$ids=array_map(static function($r){return Core::fingerprint($r['url']);},[$a,$b,$c,$d]);
$q=[$ids[0]=>$a,$ids[1]=>$b,$ids[2]=>$c];
expect(Editorial::counts($q)['high']===1,'High count');
expect(array_keys(Editorial::filter($q))===[$ids[2],$ids[0]],'Open priority ordering');
expect(count(Editorial::filter($q,'all','library'))===1,'Search by title');
expect(Editorial::filter($q,'dismissed')===[$ids[1]=>$b],'Filter closed');
expect(Editorial::filter($q,'active','','','high')===[$ids[2]=>$c],'High priority filter');
$old=$a;unset($old['note'],$old['priority'],$old['reviewer']);
expect(Editorial::normalize([$ids[0]=>$old])[$ids[0]]['priority']==='normal','Older queue migration');
$merge=Editorial::merge($q,[$ids[3]=>$d],3);
expect($merge['added']===1 && !isset($merge['queue'][$ids[1]]) && count($merge['queue'])===3,'Evict oldest closed item');
$full=Editorial::merge([$ids[0]=>$a,$ids[2]=>$c],[$ids[3]=>$d],2);
expect($full['deferred']===1 && $full['added']===0 && count($full['queue'])===2,'Preserve unresolved tips');
expect(Editorial::merge($q,[$ids[0]=>$a],3)['added']===0,'Skip existing fingerprint');
$review=Editorial::transition($a,'review',42,123);
expect($review['status']==='reviewing' && $review['reviewer']===42,'Start review');
expect(Editorial::transition($review,'dismiss',42,124)['status']==='dismissed','Dismiss in review');
expect(Editorial::transition($b,'restore',42,125)['status']==='new','Restore dismissed');
rejects(static function()use($b){Editorial::transition($b,'review',42,123);});
echo "All core and editorial tests passed.\n";
