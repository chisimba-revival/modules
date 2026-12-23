<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');

class fielddelivery extends ChisimbaObject
{
    public function init() {}

    public static function formatJournal(array $walks): string
    {
        $e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
        $totals=array_fill_keys(fieldstore::ROLES,0);
        $groups=array_fill_keys(fieldstore::GROUPS,0);
        $body='';
        foreach ($walks as $w) {
            $minutes=fn($t)=>(int)substr($t,0,2)*60+(int)substr($t,3);
            $duration=$minutes($w['end'])-$minutes($w['start']);
            $totals[$w['role']]+=$duration;
            $body.='<hr><h2>'.$e($w['date']).' · '.$e($w['area']).'</h2><p>'.$e($w['start']).' – '.$e($w['end'])
                .' · '.round($duration/60,2).' h · '.$e($w['role']).' · Group of '.$e($w['size']).'</p>'
                .'<p>Lead rifle · '.$e($w['lead']).'<br>Second rifle · '.$e($w['second']).'<br>Facilitator · '.$e($w['mentor']).'</p>';
            if (!$w['animals']) $body.='<p>No encounters</p>';
            foreach ($w['animals'] as $a) {
                $groups[$a['species']]++;
                $body.='<p>'.$e($a['species']).' · '.$e($a['number']).' · '.$e($a['structure']).' · '.$e($a['distance']).' m</p>';
            }
            $body.='<h3>Trails report</h3><p>'.nl2br($e($w['report'])).'</p><p>Signed by '.$e($w['name']).' · '.$e($w['signed'])
                .' · '.$e($w['reference']).'</p><p>Facilitator signature ____________________ Date __________</p>';
        }
        $summary='<h1>Viewing Potentially Dangerous Animals</h1><p>'.$e($walks[0]['name']).'</p>';
        foreach ($totals as $role=>$minutes) $summary.=$role.' · '.round($minutes/60,2).' h<br>';
        $summary.='<h2>'.array_sum($groups).' encounters</h2>';
        foreach ($groups as $group=>$count) $summary.=$group.' · '.$count.'<br>';
        return $summary.$body;
    }

    public function run(DateTimeImmutable $now): int
    {
        $store=$this->getObject('fieldstore','fieldlogbook');
        $failed=0;
        foreach ($store->schedules() as $row) {
            try {
                $settings=json_decode($row['payload'],true,8,JSON_THROW_ON_ERROR);
                if ($settings['day']!==(int)$now->format('N') || $row['lastday']===$now->format('Y-m-d')) continue;
                $walks=$store->journal($row['ownerid'])['walks'];
                if (!$walks) continue;
                $message=['to'=>$settings['email'],'from'=>$this->getObject('altconfig','config')->getSiteEmail(),
                    'subject'=>'Chisimba Wild · Viewing Potentially Dangerous Animals','htmlbody'=>self::formatJournal($walks)];
                // Claim before dispatch. A transport timeout can still mean the message was accepted.
                if (!$store->claim($row,$now->format('Y-m-d'))) continue;
                if (!$this->getObject('mimemailservice','mail')->send($message)) $failed++;
            } catch (Throwable $e) { $failed++; }
        }
        return $failed;
    }
}
