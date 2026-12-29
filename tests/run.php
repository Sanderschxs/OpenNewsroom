<?php
require __DIR__.'/../includes/class-core.php';
use OpenNewsroom\Core;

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
echo "All core tests passed.\n";
