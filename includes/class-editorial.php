<?php
namespace OpenNewsroom;

/** Pure queue operations used by both the admin UI and tests. */
final class Editorial {
    const CAPACITY = 300;
    const BATCH_SIZE = 6;
    const MAX_FEEDS = 12;
    const PAGE_SIZE = 20;
    const HISTORY_SIZE = 15;

    public static function active(array $row): bool {
        return in_array($row['status'] ?? '', ['new', 'reviewing'], true);
    }

    /** Normalize older 0.1 queues without dropping review notes. */
    public static function normalize(array $queue): array {
        $out = [];
        foreach ($queue as $id => $row) {
            if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id) || !is_array($row)
                || !is_string($row['title'] ?? null) || !is_string($row['url'] ?? null)) { continue; }
            $row += ['status'=>'new','feed'=>'','published'=>0,'found'=>0,'post_id'=>0,'similarity'=>0.0,
                'priority'=>'normal','note'=>'','updated'=>0,'reviewer'=>0];
            if (!in_array($row['status'], ['new','reviewing','draft','dismissed'], true)) { $row['status']='new'; }
            if (!in_array($row['priority'], ['normal','high'], true)) { $row['priority']='normal'; }
            $out[$id]=$row;
        }
        return $out;
    }

    /** Rotate through feeds, including across partial scans, rather than starving late sources. */
    public static function batch(array $feeds, int $cursor): array {
        $feeds = array_values($feeds);
        $n=count($feeds);
        if (!$n) { return []; }
        $cursor=(($cursor % $n)+$n)%$n;
        $out=[];
        for ($i=0;$i<min(self::BATCH_SIZE,$n);$i++) {
            $out[]=$feeds[($cursor+$i)%$n];
        }
        return $out;
    }

    public static function counts(array $queue): array {
        $counts=['all'=>0,'new'=>0,'reviewing'=>0,'draft'=>0,'dismissed'=>0,'high'=>0];
        foreach ($queue as $row) {
            $counts['all']++;
            if (isset($counts[$row['status']])) { $counts[$row['status']]++; }
            if (self::active($row) && $row['priority']==='high') { $counts['high']++; }
        }
        return $counts;
    }

    public static function filter(array $queue,string $status='active',string $query='',string $feed='',string $priority='all'): array {
        $query=trim($query);
        $lower=static function(string $value):string {
            return function_exists('mb_strtolower') ? mb_strtolower($value,'UTF-8') : strtolower($value);
        };
        $needle=$lower($query);
        $out=array_filter($queue,static function($row)use($status,$feed,$priority,$needle,$lower){
            if ($status==='active' && !self::active($row)) { return false; }
            if ($status!=='active' && $status!=='all' && $row['status']!==$status) { return false; }
            if ($feed!=='' && $row['feed']!==$feed) { return false; }
            if ($priority==='high' && $row['priority']!=='high') { return false; }
            return $needle==='' || strpos($lower($row['title'].' '.$row['url'].' '.$row['note']),$needle)!==false;
        });
        uasort($out,static function($a,$b){
            $prio=(int)($b['priority']==='high')<=>(int)($a['priority']==='high');
            return $prio ?: (($b['found']<=>$a['found']) ?: strcmp($a['url'],$b['url']));
        });
        return $out;
    }

    /** Evict oldest closed rows only. Never silently discard an unresolved editorial item. */
    public static function merge(array $queue,array $incoming,int $capacity=self::CAPACITY): array {
        $capacity=max(1,$capacity);
        $added=0;$deferred=0;
        foreach ($incoming as $id=>$row) {
            if (isset($queue[$id])) { continue; }
            if (count($queue)>=$capacity) {
                $oldest=null;
                foreach ($queue as $key=>$entry) {
                    if (self::active($entry)) { continue; }
                    if ($oldest===null || max($entry['updated'],$entry['found']) < max($queue[$oldest]['updated'],$queue[$oldest]['found'])) { $oldest=$key; }
                }
                if ($oldest===null) { $deferred++; continue; }
                unset($queue[$oldest]);
            }
            $queue[$id]=$row; $added++;
        }
        return ['queue'=>$queue,'added'=>$added,'deferred'=>$deferred];
    }

    public static function transition(array $row,string $operation,int $actor,int $now): array {
        $status=$row['status'];
        $allowed=[
            'review'=>['new','reviewing'],
            'reopen'=>['reviewing','new'],
            'dismiss'=>['new','dismissed'],
            'dismiss_review'=>['reviewing','dismissed'],
            'restore'=>['dismissed','new']
        ];
        if ($operation==='dismiss' && $status==='reviewing') { $operation='dismiss_review'; }
        if (!isset($allowed[$operation]) || $status!==$allowed[$operation][0]) {
            throw new \RuntimeException('Invalid status transition.');
        }
        $row['status']=$allowed[$operation][1];
        $row['updated']=$now;
        $row['reviewer']=$row['status']==='reviewing' ? $actor : 0;
        return $row;
    }
}
